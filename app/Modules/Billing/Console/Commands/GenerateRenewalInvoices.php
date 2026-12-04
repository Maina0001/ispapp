<?php

namespace Modules\Billing\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Billing\Events\InvoiceGenerated;
use Modules\Billing\Models\Invoice;
use Modules\Billing\Models\Subscription;
use Throwable;

class GenerateRenewalInvoices extends Command
{
    protected $signature = 'invoices:generate
                            {--days=3 : Generate for subscriptions expiring within this many days}
                            {--dry-run : Show what would be generated}';

    protected $description = 'Generate renewal invoices for subscriptions nearing expiry.';

    public function handle(): int
    {
        $days   = (int) $this->option('days');
        $cutoff = now()->addDays($days);

        $subscriptions = Subscription::query()
            ->where('status', 'active')
            ->whereBetween('expires_at', [now(), $cutoff])
            ->with(['customer:id,name,phone_number', 'plan:id,name,price'])
            ->get();

        if ($subscriptions->isEmpty()) {
            $this->info('No subscriptions approaching expiry.');
            return self::SUCCESS;
        }

        $this->info("Found {$subscriptions->count()} subscription(s) approaching expiry.");

        if ($this->option('dry-run')) {
            $this->warn('DRY RUN — would generate:');
            foreach ($subscriptions as $sub) {
                $this->line("  Subscription #{$sub->id} — customer={$sub->customer?->name} plan={$sub->plan?->name} expires={$sub->expires_at}");
            }
            return self::SUCCESS;
        }

        $created = 0;
        $skipped = 0;

        foreach ($subscriptions as $subscription) {
            try {
                $plan = $subscription->plan;
                $customer = $subscription->customer;

                if (! $plan || ! $customer) {
                    Log::warning('invoices:generate skipped — missing plan or customer', [
                        'subscription_id' => $subscription->id,
                    ]);
                    $skipped++;
                    continue;
                }

                // Idempotency: one invoice per subscription per billing period.
                // A period is identified by the subscription's current expires_at.
                $exists = Invoice::where('customer_id', $customer->id)
                    ->where('due_date', $subscription->expires_at)
                    ->where('status', '!=', 'cancelled')
                    ->exists();

                if ($exists) {
                    $skipped++;
                    continue;
                }

                DB::transaction(function () use ($subscription, $customer, $plan) {
                    $invoice = Invoice::create([
                        'tenant_id'      => $subscription->tenant_id,
                        'customer_id'    => $customer->id,
                        'invoice_number' => $this->nextInvoiceNumber($subscription->tenant_id),
                        'amount'         => $plan->price,
                        'tax_amount'     => 0,
                        'total_amount'   => $plan->price,
                        'balance'        => $plan->price,
                        'status'         => 'unpaid',
                        'due_date'       => $subscription->expires_at,
                    ]);

                    event(new InvoiceGenerated($invoice));

                    return $invoice;
                });

                $created++;

                Log::info('Renewal invoice generated.', [
                    'subscription_id' => $subscription->id,
                    'customer_id'     => $customer->id,
                    'plan_id'         => $plan->id,
                ]);
            } catch (Throwable $e) {
                Log::error('invoices:generate failed for subscription.', [
                    'subscription_id' => $subscription->id,
                    'error'           => $e->getMessage(),
                ]);
            }
        }

        $this->info("Created: {$created}, Skipped: {$skipped}");

        return self::SUCCESS;
    }

    protected function nextInvoiceNumber(int $tenantId): string
    {
        // Format: INV-{YYYYMM}-{tenant}-{sequence}
        $prefix = 'INV-' . now()->format('Ym') . '-' . $tenantId . '-';

        $last = Invoice::where('invoice_number', 'like', $prefix . '%')
            ->orderByDesc('id')
            ->value('invoice_number');

        $next = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix . str_pad((string) $next, 5, '0', STR_PAD_LEFT);
    }
}