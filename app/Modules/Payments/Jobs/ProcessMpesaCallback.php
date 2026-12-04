<?php

namespace Modules\Payments\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Arr;
use Modules\Payments\Events\MpesaTransactionCompleted;
use Modules\Payments\Models\MpesaTransaction;

class ProcessMpesaCallback implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(protected MpesaTransaction $transaction) {}

    public function handle(): void
    {
        $payload    = is_array($this->transaction->raw_payload) ? $this->transaction->raw_payload : [];
        $stk        = data_get($payload, 'Body.stkCallback', []);
        $resultCode = data_get($stk, 'ResultCode');
        $resultDesc = data_get($stk, 'ResultDesc');

        $items = Arr::wrap(data_get($stk, 'CallbackMetadata.Item', []));
        $meta  = [];
        foreach ($items as $item) {
            if (is_array($item) && isset($item['Name'])) {
                $meta[$item['Name']] = $item['Value'] ?? null;
            }
        }

        if ((int) $resultCode === 0) {
            $receiptNumber = $meta['MpesaReceiptNumber'] ?? $this->transaction->mpesa_receipt_number;

            $this->transaction->update([
                'status'               => 'completed',
                'mpesa_receipt_number' => $receiptNumber,
                'result_code'          => (int) $resultCode,
                'result_desc'          => $resultDesc,
            ]);

            $this->transaction->refresh();

            event(new MpesaTransactionCompleted($this->transaction));
        } else {
            $this->transaction->update([
                'status'      => 'failed',
                'result_code' => is_numeric($resultCode) ? (int) $resultCode : null,
                'result_desc' => $resultDesc,
            ]);
        }
    }
}