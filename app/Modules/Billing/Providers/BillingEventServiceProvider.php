<?php

namespace Modules\Billing\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Modules\Billing\Events\InvoiceGenerated;
use Modules\Billing\Events\InvoiceOverdue;
use Modules\Billing\Events\InvoicePaid;
use Modules\Billing\Events\SubscriptionCreated;
use Modules\Billing\Events\SubscriptionExpired;
use Modules\Billing\Events\SubscriptionReactivated;
use Modules\Billing\Listeners\CancelSubscriptions;
use Modules\Billing\Listeners\ReconcileInvoice;
use Modules\Billing\Listeners\StartBillingCycle;
use Modules\Network\Events\RadiusAccountCreated;
use Modules\Network\Events\ServiceDeprovisioned;
use Modules\Payments\Events\PaymentReceived;

class BillingEventServiceProvider extends ServiceProvider
{
    /**
     * The event to listener mappings for the Billing module.
     *
     * @var array<class-string, array<int, class-string>>
     */
    protected $listen = [
        // Payment received → apply payment to invoices / ledger
        PaymentReceived::class => [
            ReconcileInvoice::class,
        ],

        // RADIUS account provisioned → activate subscription billing cycle
        RadiusAccountCreated::class => [
            StartBillingCycle::class,
        ],

        // Service deprovisioned → cancel recurring subscriptions
        ServiceDeprovisioned::class => [
            CancelSubscriptions::class,
        ],

        // Optional / module-specific billing events
        InvoiceGenerated::class => [],
        InvoicePaid::class => [],
        InvoiceOverdue::class => [],
        SubscriptionCreated::class => [],
        SubscriptionExpired::class => [],
        SubscriptionReactivated::class => [],
    ];
}