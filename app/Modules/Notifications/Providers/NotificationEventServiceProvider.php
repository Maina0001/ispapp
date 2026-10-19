<?php

namespace Modules\Notifications\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Modules\Billing\Events\InvoiceGenerated;
use Modules\Billing\Events\SubscriptionExpiringSoon;
use Modules\Notifications\Listeners\SendExpiryReminder;
use Modules\Notifications\Listeners\SendInvoiceNotification;

class NotificationEventServiceProvider extends ServiceProvider
{
    protected $listen = [
        InvoiceGenerated::class => [
            SendInvoiceNotification::class,
        ],
        SubscriptionExpiringSoon::class => [
            SendExpiryReminder::class,
        ],
    ];
}