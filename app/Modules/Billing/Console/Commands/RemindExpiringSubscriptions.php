<?php

namespace Modules\Billing\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Modules\Billing\Events\SubscriptionExpiringSoon;
use Modules\Billing\Models\Subscription;

class RemindExpiringSubscriptions extends Command
{
    protected $signature = 'subscriptions:remind
                            {--dry-run : Show who would be reminded}';

    protected $description = 'Send reminder events for subscriptions nearing expiry.';

    /**
     * Which reminders to send and how to detect if they've already gone out.
     * Each entry: [daysBeforeExpiry, sentAtColumn]
     */
    protected array $reminders = [
        [7, 'reminder_7d_sent_at'],
        [3, 'reminder_3d_sent_at'],
        [1, 'reminder_1d_sent_at'],
    ];

    public function handle(): int
    {
        $totalSent = 0;

        foreach ($this->reminders as [$days, $column]) {
            $sent = $this->processReminderWindow($days, $column);
            $totalSent += $sent;
        }

        $this->info("Reminders sent: {$totalSent}");

        return self::SUCCESS;
    }

    protected function processReminderWindow(int $days, string $column): int
    {
        // Window: subscriptions that expire within the next $days days
        // AND haven't had this reminder sent yet.
        $subscriptions = Subscription::query()
            ->where('status', 'active')
            ->whereNull($column)
            ->whereBetween('expires_at', [
                now()->addDays($days - 1),
                now()->addDays($days),
            ])
            ->with(['customer:id,name,phone_number', 'plan:id,name'])
            ->get();

        if ($subscriptions->isEmpty()) {
            return 0;
        }

        if ($this->option('dry-run')) {
            $this->warn("DRY RUN — {$days}-day reminders (would send {$subscriptions->count()}):");
            foreach ($subscriptions as $sub) {
                $this->line("  Subscription #{$sub->id} customer={$sub->customer?->name}");
            }
            return 0;
        }

        $sent = 0;

        foreach ($subscriptions as $subscription) {
            // Mark as sent first to prevent double-send if the command reruns mid-loop.
            $subscription->update([$column => now()]);

            event(new SubscriptionExpiringSoon($subscription->fresh(), $days));

            $sent++;

            Log::info('Expiry reminder dispatched.', [
                'subscription_id' => $subscription->id,
                'customer_id'     => $subscription->customer_id,
                'days_remaining'  => $days,
            ]);
        }

        return $sent;
    }
}