<?php

use Illuminate\Support\Facades\Schedule;
use Modules\Billing\Console\Commands\ExpireSubscriptions;
use Modules\Billing\Events\SubscriptionExpired;
use Modules\Network\Listeners\ExpireNetworkAccess;

// Expire subscriptions that have passed their expiry date.

//

// Expire subscriptions past their expires_at
Schedule::command('subscriptions:expire')
    ->hourly()
    ->withoutOverlapping()
    ->onOneServer();

// Generate renewal invoices for subs expiring soon
Schedule::command('invoices:generate')
    ->dailyAt('06:00')
    ->withoutOverlapping()
    ->onOneServer();

// Send renewal reminders — runs hourly to catch the daily windows
Schedule::command('subscriptions:remind')
    ->hourly()
    ->withoutOverlapping()
    ->onOneServer();
// Schedule::command('subscriptions:expire')->hourly();
// Schedule::command('invoices:generate')->dailyAt('06:00');
// Schedule::command('mpesa:verify-pending')->everyFiveMinutes();
// Schedule::command('mpesa:reconcile')->dailyAt('02:00');