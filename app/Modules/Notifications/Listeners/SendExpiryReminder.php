<?php

namespace Modules\Notifications\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Modules\Billing\Events\SubscriptionExpiringSoon;
use Throwable;

class SendExpiryReminder implements ShouldQueue
{
    public string $queue = 'notifications';
    public int $tries   = 3;

    public function backoff(): array
    {
        return [15, 60, 180];
    }

    public function handle(SubscriptionExpiringSoon $event): void
    {
        $subscription = $event->subscription;
        $customer     = $subscription->customer;

        if (! $customer || ! $customer->phone_number) {
            Log::warning('SendExpiryReminder: no customer or phone.', [
                'subscription_id' => $subscription->id,
            ]);
            return;
        }

        $days = $event->daysRemaining;

        $message = match (true) {
            $days <= 1 => "URGENT: Your internet expires tomorrow. Pay now to avoid disconnection.",
            default    => "Your internet expires in {$days} days. Renew to stay online.",
        };

        try {
            Log::info('SendExpiryReminder: would send SMS.', [
                'to'              => $customer->phone_number,
                'subscription_id' => $subscription->id,
                'days_remaining'  => $days,
                'message'         => $message,
            ]);

            // Example (uncomment when SMS is wired):
            // app(SmsService::class)->send($customer->phone_number, $message);
        } catch (Throwable $e) {
            Log::error('SendExpiryReminder failed.', [
                'subscription_id' => $subscription->id,
                'error'           => $e->getMessage(),
            ]);
            throw $e;
        }
    }
}