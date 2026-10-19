<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Modules\Billing\Models\Invoice;
use Modules\Billing\Models\Subscription;
use Modules\Customer\Models\Customer;
use Modules\Network\Models\ServicePlan;

class TestInvoicingFlow extends Command
{
    protected $signature   = 'isp:test-invoicing {--clean : Delete test data after the run}';
    protected $description = 'End-to-end test of invoice generation and renewal reminders.';

    public function handle(): int
    {
        $this->info('=== Invoicing Flow Test ===');
        $token = strtoupper(substr(md5(uniqid('', true)), 0, 6));
        $this->line("   Run token: {$token}");

        // ─────────── Prep ───────────
        $this->newLine();
        $this->info('--- 1. Clean previous test data ---');
        $this->cleanup();

        $this->newLine();
        $this->info('--- 2. Create test data ---');
        $customer = $this->createCustomer($token);
        $plan     = $this->getOrCreatePlan();

        // ─────────── Invoice generation ───────────
        $this->newLine();
        $this->info('--- 3. Create a subscription expiring in 2 days ---');
        $sub = $this->createSubscription($customer, $plan, now()->addDays(2));
        $this->line("   Subscription id={$sub->id}, expires_at={$sub->expires_at}");

        $this->newLine();
        $this->info('--- 4. Run invoices:generate ---');
        $this->call('invoices:generate');

        $this->newLine();
        $this->info('--- 5. Verify invoice created ---');
        $invoice = Invoice::where('customer_id', $customer->id)->first();

        $ok = true;

        if ($invoice) {
            $this->line("   ✓ Invoice id={$invoice->id}, number={$invoice->invoice_number}");
            $this->line("     amount={$invoice->amount}, balance={$invoice->balance}, status={$invoice->status}");
            $this->line("     due_date={$invoice->due_date}");
        } else {
            $this->error('   ✗ No invoice created');
            $ok = false;
        }

        // ─────────── Idempotency ───────────
        $this->newLine();
        $this->info('--- 6. Run invoices:generate again (should skip) ---');
        $this->call('invoices:generate');

        $invoiceCount = Invoice::where('customer_id', $customer->id)->count();
        if ($invoiceCount === 1) {
            $this->line('   ✓ Idempotent — still exactly 1 invoice');
        } else {
            $this->error("   ✗ Idempotency broken — {$invoiceCount} invoices found (expected 1)");
            $ok = false;
        }

        // ─────────── Reminders ───────────
        $this->newLine();
        $this->info('--- 7. Move expiry into 1-day window ---');
        $sub->update(['expires_at' => now()->addHours(20)]);
        $sub->refresh();
        $this->line("   expires_at={$sub->expires_at}");

        $this->newLine();
        $this->info('--- 8. Run subscriptions:remind ---');
        $this->call('subscriptions:remind');

        $sub->refresh();
        if ($sub->reminder_1d_sent_at) {
            $this->line("   ✓ reminder_1d_sent_at={$sub->reminder_1d_sent_at}");
        } else {
            $this->error('   ✗ reminder_1d_sent_at not set');
            $ok = false;
        }

        // ─────────── Reminder idempotency ───────────
        $this->newLine();
        $this->info('--- 9. Run subscriptions:remind again (should skip) ---');
        $before = $sub->reminder_1d_sent_at?->toDateTimeString();
        $this->call('subscriptions:remind');
        $sub->refresh();

        if ($sub->reminder_1d_sent_at?->toDateTimeString() === $before) {
            $this->line('   ✓ Idempotent — reminder timestamp unchanged');
        } else {
            $this->error('   ✗ Reminder was sent twice');
            $ok = false;
        }

        // ─────────── Summary ───────────
        $this->newLine();
        if ($ok) {
            $this->info('✓ INVOICING FLOW WORKS');
        } else {
            $this->error('✗ INVOICING FLOW BROKEN');
        }

        $this->newLine();
        $this->line('   Test data retained for inspection:');
        $this->line("     Customer id={$customer->id}");
        $this->line("     Subscription id={$sub->id}");
        if ($invoice) {
            $this->line("     Invoice id={$invoice->id}");
        }
        $this->line('   Run with --clean to remove test data.');

        if ($this->option('clean')) {
            $this->newLine();
            $this->info('--- Cleaning up ---');
            $this->cleanup();
            $this->line('   Cleaned.');
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }

    protected function createCustomer(string $token): Customer
    {
        $mac = '02:' . implode(':', array_map(
            fn () => str_pad(dechex(random_int(0, 255)), 2, '0', STR_PAD_LEFT),
            range(1, 5),
        ));

        $customer = Customer::create([
            'tenant_id'    => 1,
            'name'         => "Invoice Test {$token}",
            'phone_number' => '2547' . random_int(10000000, 99999999),
            'email'        => "invoice-{$token}@example.com",
            'status'       => 'active',
            'mac_address'  => $mac,
        ]);

        $this->line("   Customer id={$customer->id}, mac={$mac}");
        return $customer;
    }

    protected function getOrCreatePlan(): ServicePlan
    {
        $plan = ServicePlan::firstOrCreate(
            ['name' => 'Test Renewal Plan'],
            [
                'tenant_id'        => 1,
                'price'            => 1000,
                'duration_minutes' => 43200, // 30 days
                'bandwidth_limit'  => '10M/10M',
                'is_public'        => false,
            ]
        );

        $this->line("   Plan id={$plan->id}, price={$plan->price}");
        return $plan;
    }

    protected function createSubscription(Customer $customer, ServicePlan $plan, $expiresAt): Subscription
    {
        return Subscription::create([
            'tenant_id'   => 1,
            'customer_id' => $customer->id,
            'plan_id'     => $plan->id,
            'status'      => 'active',
            'starts_at'   => now(),
            'expires_at'  => $expiresAt,
        ]);
    }

    protected function cleanup(): void
    {
        $customers = Customer::where('name', 'like', 'Invoice Test%')->get();

        foreach ($customers as $customer) {
            Invoice::where('customer_id', $customer->id)->delete();
            Subscription::where('customer_id', $customer->id)->delete();
        }

        Customer::where('name', 'like', 'Invoice Test%')->delete();
        $this->line('   Cleaned.');
    }
}