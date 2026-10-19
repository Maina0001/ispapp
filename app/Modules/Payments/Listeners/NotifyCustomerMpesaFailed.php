<?php

namespace Modules\Payments\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Modules\Payments\Events\MpesaTransactionFailed;

class NotifyCustomerMpesaFailed implements ShouldQueue
{
    public string $queue = 'notifications';

    public function handle(MpesaTransactionFailed $event): void
    {
        Log::info('M-Pesa transaction failed.', [
            'transaction_id' => $event->transaction->id,
            'phone'          => $event->transaction->phone,
            'reason'         => $event->reason,
        ]);
        // TODO: wire to SMS gateway
    }
}