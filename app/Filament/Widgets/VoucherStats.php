<?php

namespace App\Filament\Widgets;

use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Modules\Billing\Models\Voucher;

class VoucherStats extends BaseWidget
{
    protected static ?int $sort = 2;

    protected function getStats(): array
    {
        return [
            Stat::make('Unused vouchers', Voucher::where('status', 'unused')->count())
                ->description('Ready to sell')
                ->color('success')
                ->icon('heroicon-o-ticket'),

            Stat::make('Redeemed today', Voucher::where('status', 'redeemed')
                ->whereDate('redeemed_at', today())
                ->count())
                ->color('primary')
                ->icon('heroicon-o-check-circle'),

            Stat::make('Value in circulation',
                'Ksh ' . number_format(Voucher::where('status', 'unused')->sum('price')))
                ->description('Unused voucher value')
                ->icon('heroicon-o-banknotes'),
        ];
    }
}