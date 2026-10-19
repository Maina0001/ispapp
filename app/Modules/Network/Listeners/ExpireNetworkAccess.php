<?php

namespace Modules\Network\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Modules\Billing\Events\SubscriptionExpired;
use Modules\Network\Services\ProvisioningService;
use Throwable;

class ExpireNetworkAccess implements ShouldQueue
{
    use InteractsWithQueue;

    public string $queue = 'network';
    public int $tries   = 5;

    public function backoff(): array
    {
        return [15, 60, 180, 600, 1800];
    }

    public function __construct(
        protected ProvisioningService $provisioningService,
    ) {}

    public function handle(SubscriptionExpired $event): void
    {
        $subscription = $event->subscription;
        $customer     = $subscription->customer;

        if (! $customer) {
            Log::warning('ExpireNetworkAccess: subscription has no customer.', [
                'subscription_id' => $subscription->id,
            ]);
            return;
        }

        if (! $customer->mac_address) {
            Log::warning('ExpireNetworkAccess: customer has no MAC address.', [
                'customer_id' => $customer->id,
            ]);
            return;
        }

        try {
            $this->provisioningService->deprovisionCustomerService(
                $customer,
                reason: 'subscription_expired',
            );

            Log::info('ExpireNetworkAccess: access disabled.', [
                'subscription_id' => $subscription->id,
                'customer_id'     => $customer->id,
            ]);
        } catch (Throwable $e) {
            Log::error('ExpireNetworkAccess failed.', [
                'subscription_id' => $subscription->id,
                'customer_id'     => $customer->id,
                'attempt'         => $this->attempts(),
                'error'           => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    public function failed(SubscriptionExpired $event, Throwable $e): void
    {
        Log::critical('ExpireNetworkAccess permanently failed.', [
            'subscription_id' => $event->subscription->id,
            'customer_id'     => $event->subscription->customer_id,
            'error'           => $e->getMessage(),
        ]);
    }
}