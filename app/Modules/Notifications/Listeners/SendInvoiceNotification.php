<?php

namespace Modules\Notifications\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Modules\Billing\Events\InvoiceGenerated;
use Throwable;

class SendInvoiceNotification implements ShouldQueue
{
    public string $queue = 'notifications';
    public int $tries   = 3;

    public function backoff(): array
    {
        return [15, 60, 180];
    }

    public function handle(InvoiceGenerated $event): void
    {
        $invoice  = $event->invoice;
        $customer = $invoice->customer;

        if (! $customer || ! $customer->phone_number) {
            Log::warning('SendInvoiceNotification: no customer or phone.', [
                'invoice_id' => $invoice->id,
            ]);
            return;
        }

        try {
            // TODO: wire to your SMS gateway (Africa's Talking, Twilio,tiara etc.)
            Log::info('SendInvoiceNotification: would send SMS.', [
                'to'             => $customer->phone_number,
                'invoice_id'     => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'amount'         => $invoice->amount,
                'due_date'       => $invoice->due_date?->toDateString(),
            ]);

            // Example (uncomment when SMS is wired):
            // app(SmsService::class)->send(
            //     $customer->phone_number,
            //     "Your internet bill of KES {$invoice->amount} is due on {$invoice->due_date->toDateString()}. "
            //     . "Invoice: {$invoice->invoice_number}. Pay via M-Pesa to stay online."
            // );
        } catch (Throwable $e) {
            Log::error('SendInvoiceNotification failed.', [
                'invoice_id' => $invoice->id,
                'error'      => $e->getMessage(),
            ]);
            throw $e;
        }
    }
}