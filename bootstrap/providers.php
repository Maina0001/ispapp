<?php

return [
    App\Providers\AppServiceProvider::class,
    App\Providers\EventServiceProvider::class,
    App\Providers\Filament\AdminPanelProvider::class,
    App\Providers\HorizonServiceProvider::class,
    Modules\Billing\Providers\BillingServiceProvider::class,
    Modules\Billing\Providers\BillingEventServiceProvider::class,
    Modules\Customer\Providers\CustomerEventServiceProvider::class,
    Modules\Customer\Providers\CustomerServiceProvider::class,
    Modules\Network\Providers\NetworkEventServiceProvider::class,
    Modules\Network\Providers\NetworkServiceProvider::class,
    Modules\Notifications\Providers\NotificationEventServiceProvider::class,
    Modules\Payments\Providers\PaymentEventServiceProvider::class,
    Modules\Payments\Providers\PaymentsServiceProvider::class,
    Modules\Reporting\Providers\ReportingServiceProvider::class,
];
