<?php

namespace Modules\Billing\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Modules\Billing\Events\SubscriptionExpired;
use Modules\Billing\Models\Subscription;
use Throwable;

class ExpireSubscriptions extends Command
{
    protected $signature = 'subscriptions:expire
                            {--dry-run : Show what would be expired without changing anything}
                            {--grace=0 : Grace period in minutes after expires_at}';

    protected $description = 'Mark active subscriptions past their expiry as expired and fire SubscriptionExpired.';

    public function handle(): int
    {
        $grace  = (int) $this->option('grace');
        $cutoff = now()->subMinutes($grace);

        $query = Subscription::query()
            ->where('status', 'active')
            ->where('expires_at', '<', $cutoff);

        $count = (clone $query)->count();

        if ($count === 0) {
            $this->info('No subscriptions to expire.');
            return self::SUCCESS;
        }

        if ($this->option('dry-run')) {
            $this->warn("DRY RUN — would expire {$count} subscription(s):");
            $query->with(['customer:id,name,mac_address', 'plan:id,name'])
                ->chunkById(100, function ($subs) {
                    foreach ($subs as $sub) {
                        $this->line("  #{$sub->id} customer={$sub->customer?->name} plan={$sub->plan?->name} expires={$sub->expires_at}");
                    }
                });
            return self::SUCCESS;
        }

        $this->info("Expiring {$count} subscription(s)...");
        $expired = 0;
        $failed  = 0;

        $query->with(['customer', 'plan'])
            ->chunkById(100, function ($subs) use (&$expired, &$failed) {
                foreach ($subs as $subscription) {
                    try {
                        $subscription->update([
                            'status'     => 'expired',
                            'expired_at' => now(),
                        ]);

                        event(new SubscriptionExpired($subscription->fresh()));

                        $expired++;

                        Log::info('Subscription expired.', [
                            'subscription_id' => $subscription->id,
                            'customer_id'     => $subscription->customer_id,
                            'expires_at'      => $subscription->expires_at?->toIso8601String(),
                        ]);
                    } catch (Throwable $e) {
                        $failed++;
                        Log::error('Failed to expire subscription.', [
                            'subscription_id' => $subscription->id,
                            'error'           => $e->getMessage(),
                        ]);
                    }
                }
            });

        $this->info("Expired: {$expired}" . ($failed ? ", failed: {$failed}" : ''));

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}