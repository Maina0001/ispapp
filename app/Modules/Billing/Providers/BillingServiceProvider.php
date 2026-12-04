<?php

namespace Modules\Billing\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\Billing\Console\Commands\ExpireSubscriptions;
use Modules\Billing\Console\Commands\RemindExpiringSubscriptions;
use Modules\Billing\Console\Commands\generateRenewalInvoices;
use Modules\Billing\Events\InvoiceGenerated;

class BillingServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->commands([
            \Modules\Billing\Console\Commands\ExpireSubscriptions::class,
            \Modules\Billing\Console\Commands\GenerateRenewalInvoices::class,
            \Modules\Billing\Console\Commands\RemindExpiringSubscriptions::class,
        ]);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // This is the "Automated Fix"
        // It tells Laravel to look for migrations inside this module's directory
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
    }
}
