<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;
use Modules\Customer\Models\Customer;
use Modules\Network\Models\RadiusAccount;

class LiveSessions extends Page
{
    protected static ?string $navigationIcon  = 'heroicon-o-signal';
    protected static ?string $navigationGroup = 'Monitoring';
    protected static ?string $navigationLabel = 'Live Sessions';
    protected static ?int    $navigationSort  = 100;

    protected static string $view = 'filament.pages.live-sessions';

    public array $sessions = [];
    public ?string $error = null;
    public ?string $lastRefresh = null;

    public function mount(): void
    {
        $this->refresh();
    }

    public function refresh(): void
    {
        try {
            $this->sessions = RadiusAccount::query()
                ->where('value', 'NOT LIKE', 'DISABLED_%')
                ->orderBy('username')
                ->get()
                ->map(function (RadiusAccount $acc) {
                    $customer = Customer::where('mac_address', $acc->username)->first();
                    $sub      = $customer?->currentSubscription();

                    return [
                        'mac'      => $acc->username,
                        'name'     => $customer?->name ?? '—',
                        'phone'    => $customer?->phone_number ?? '—',
                        'plan'     => $sub?->plan?->name ?? '—',
                        'expires'  => $sub?->expires_at?->format('d M H:i') ?? '—',
                        'expired'  => $sub?->expires_at?->isPast() ?? false,
                        'status'   => 'Authorized',
                    ];
                })
                ->toArray();

            $this->error = null;
            $this->lastRefresh = now()->format('H:i:s');
        } catch (\Throwable $e) {
            $this->error = $e->getMessage();
            $this->sessions = [];
            $this->lastRefresh = now()->format('H:i:s');
        }
    }
}