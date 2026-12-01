<?php

namespace App\Filament\Widgets;

use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Modules\Customer\Models\Customer;
use Modules\Network\Models\RadiusAccount;
use Modules\Payments\Models\MpesaTransaction;
use Modules\Payments\Models\Payment;

class StatsOverview extends BaseWidget
{
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $revenueToday    = Payment::whereDate('paid_at', today())->sum('amount');
        $revenueMonth    = Payment::whereMonth('paid_at', now()->month)
                                   ->whereYear('paid_at', now()->year)
                                   ->sum('amount');
        $activeCustomers = Customer::where('status', 'active')->count();
        $pendingPayments = MpesaTransaction::where('status', 'pending')
                                           ->where('created_at', '>', now()->subMinutes(10))
                                           ->count();
        $failedToday     = MpesaTransaction::where('status', 'failed')
                                           ->whereDate('created_at', today())
                                           ->count();
        $radiusUsers     = RadiusAccount::where('value', 'NOT LIKE', 'DISABLED_%')->count();

        return [
            Stat::make('Revenue today', 'Ksh ' . number_format($revenueToday))
                ->description('Completed payments')
                ->color('success')
                ->icon('heroicon-o-banknotes'),

            Stat::make('Revenue this month', 'Ksh ' . number_format($revenueMonth))
                ->description(now()->format('F Y'))
                ->icon('heroicon-o-chart-bar'),

            Stat::make('Active customers', $activeCustomers)
                ->description("{$radiusUsers} RADIUS accounts")
                ->icon('heroicon-o-users'),

            Stat::make('Pending payments', $pendingPayments)
                ->description('Waiting for callback')
                ->color($pendingPayments > 0 ? 'warning' : 'success')
                ->icon('heroicon-o-clock'),

            Stat::make('Failed today', $failedToday)
                ->description('Cancelled or errored')
                ->color($failedToday > 0 ? 'danger' : 'success')
                ->icon('heroicon-o-exclamation-triangle'),
        ];
    }
}