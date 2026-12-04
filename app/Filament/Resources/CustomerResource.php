<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CustomerResource\Pages;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Modules\Customer\Events\CustomerSuspended;
use Modules\Customer\Models\Customer;
use Modules\Network\Interfaces\NetworkDriverInterface;

class CustomerResource extends Resource
{
    protected static ?string $model = Customer::class;
    protected static ?string $navigationIcon       = 'heroicon-o-users';
    protected static ?string $navigationGroup      = 'Customers';
    protected static ?string $navigationLabel      = 'Customers';
    protected static ?string $recordTitleAttribute = 'name';
    protected static ?int    $navigationSort       = 5;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Customer Info')->schema([
                Forms\Components\TextInput::make('name')
                    ->required()
                    ->maxLength(255),

                Forms\Components\TextInput::make('phone_number')
                    ->tel()
                    ->maxLength(20),

                Forms\Components\TextInput::make('email')
                    ->email()
                    ->maxLength(255),

                Forms\Components\TextInput::make('mac_address')
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->placeholder('AA:BB:CC:DD:EE:FF')
                    ->rule('regex:/^([0-9A-Fa-f]{2}:){5}[0-9A-Fa-f]{2}$/')
                    ->helperText('Device MAC — used for RADIUS authentication'),

                Forms\Components\Select::make('status')
                    ->options([
                        'lead'      => 'Lead (unpaid)',
                        'active'    => 'Active',
                        'suspended' => 'Suspended',
                        'inactive'  => 'Inactive',
                    ])
                    ->required(),

                Forms\Components\Hidden::make('tenant_id')
                    ->default(fn () => auth()->user()->tenant_id ?? 1),
            ])->columns(2),
        ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('Customer')->schema([
                Infolists\Components\TextEntry::make('name'),
                Infolists\Components\TextEntry::make('phone_number')->placeholder('—'),
                Infolists\Components\TextEntry::make('email')->placeholder('—'),
                Infolists\Components\TextEntry::make('mac_address')->fontFamily('mono')->copyable(),
                Infolists\Components\TextEntry::make('status')->badge()->color(fn ($state) => match ($state) {
                    'active'    => 'success',
                    'suspended' => 'warning',
                    'lead'      => 'gray',
                    'inactive'  => 'danger',
                    default     => 'gray',
                }),
                Infolists\Components\TextEntry::make('created_at')->dateTime(),
            ])->columns(2),

            Infolists\Components\Section::make('Current Subscription')->schema([
                Infolists\Components\TextEntry::make('current_plan')
                    ->label('Plan')
                    ->getStateUsing(fn (Customer $c) => $c->currentSubscription()?->plan?->name ?? 'No active subscription'),

                Infolists\Components\TextEntry::make('current_expires')
                    ->label('Expires')
                    ->getStateUsing(fn (Customer $c) => $c->currentSubscription()?->expires_at?->format('d M Y H:i') ?? '—')
                    ->color(fn (Customer $c) => $c->currentSubscription()?->expires_at?->isPast() ? 'danger' : 'success'),
            ])->columns(2),

            Infolists\Components\Section::make('Recent Payments')->schema([
                Infolists\Components\RepeatableEntry::make('payments')
                    ->getStateUsing(fn (Customer $c) => $c->payments()->latest()->limit(10)->get())
                    ->schema([
                        Infolists\Components\TextEntry::make('gateway_reference')->label('Reference')->fontFamily('mono'),
                        Infolists\Components\TextEntry::make('amount')->money('KES'),
                        Infolists\Components\TextEntry::make('status')->badge(),
                        Infolists\Components\TextEntry::make('paid_at')->dateTime(),
                    ])
                    ->columns(4),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('phone_number')
                    ->searchable()
                    ->copyable()
                    ->placeholder('—'),

                Tables\Columns\TextColumn::make('mac_address')
                    ->searchable()
                    ->copyable()
                    ->fontFamily('mono')
                    ->size('sm'),

                Tables\Columns\BadgeColumn::make('status')->colors([
                    'gray'    => 'lead',
                    'success' => 'active',
                    'warning' => 'suspended',
                    'danger'  => 'inactive',
                ]),

                Tables\Columns\TextColumn::make('current_plan')
                    ->label('Plan')
                    ->getStateUsing(fn (Customer $c) => $c->currentSubscription()?->plan?->name ?? '—'),

                Tables\Columns\TextColumn::make('current_expires')
                    ->label('Expires')
                    ->getStateUsing(fn (Customer $c) => $c->currentSubscription()?->expires_at?->format('d M H:i') ?? '—')
                    ->color(fn (Customer $c) => $c->currentSubscription()?->expires_at?->isPast() ? 'danger' : 'success'),

                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options([
                    'lead'      => 'Lead',
                    'active'    => 'Active',
                    'suspended' => 'Suspended',
                    'inactive'  => 'Inactive',
                ]),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make(),

                Tables\Actions\Action::make('suspend')
                    ->icon('heroicon-o-pause')
                    ->color('warning')
                    ->visible(fn (Customer $c) => $c->status === 'active')
                    ->requiresConfirmation()
                    ->form([
                        Forms\Components\TextInput::make('reason')
                            ->required()
                            ->default('Manual suspension by admin'),
                    ])
                    ->action(function (Customer $customer, array $data) {
                        $customer->update(['status' => 'suspended']);
                        event(new CustomerSuspended($customer));
                        Notification::make()
                            ->title("{$customer->name} suspended")
                            ->body('Network access has been disabled.')
                            ->success()
                            ->send();
                    }),

                Tables\Actions\Action::make('reactivate')
                    ->icon('heroicon-o-play')
                    ->color('success')
                    ->visible(fn (Customer $c) => $c->status === 'suspended')
                    ->requiresConfirmation()
                    ->action(function (Customer $customer) {
                        $customer->update(['status' => 'active']);
                        $sub = $customer->currentSubscription();
                        if ($sub) {
                            event(new \Modules\Billing\Events\SubscriptionCreated($sub));
                        }
                        Notification::make()
                            ->title("{$customer->name} reactivated")
                            ->body('Network access restored if subscription is valid.')
                            ->success()
                            ->send();
                    }),

                Tables\Actions\Action::make('kick')
                    ->icon('heroicon-o-bolt-slash')
                    ->label('Kick session')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->action(function (Customer $customer) {
                        try {
                            app(NetworkDriverInterface::class)->disconnectUser($customer->mac_address);
                            Notification::make()
                                ->title('Session kicked')
                                ->body('The device will need to reconnect.')
                                ->success()
                                ->send();
                        } catch (\Throwable $e) {
                            Notification::make()
                                ->title('Kick failed')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListCustomers::route('/'),
            'create' => Pages\CreateCustomer::route('/create'),
            'view'   => Pages\ViewCustomer::route('/{record}'),
            'edit'   => Pages\EditCustomer::route('/{record}/edit'),
        ];
    }
}