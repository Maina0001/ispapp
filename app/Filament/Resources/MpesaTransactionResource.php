<?php

namespace App\Filament\Resources;

use App\Filament\Resources\MpesaTransactionResource\Pages;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Modules\Payments\Models\MpesaTransaction;
use Modules\Payments\Services\MpesaService;

class MpesaTransactionResource extends Resource
{
    protected static ?string $model = MpesaTransaction::class;
    protected static ?string $navigationIcon       = 'heroicon-o-banknotes';
    protected static ?string $navigationGroup      = 'Sales';
    protected static ?string $navigationLabel      = 'M-Pesa Payments';
    protected static ?string $modelLabel           = 'M-Pesa Transaction';
    protected static ?string $recordTitleAttribute = 'checkout_request_id';
    protected static ?int    $navigationSort       = 30;

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('checkout_request_id')
                    ->label('Checkout ID')
                    ->searchable()
                    ->copyable()
                    ->fontFamily('mono')
                    ->size('sm')
                    ->limit(30),

                Tables\Columns\TextColumn::make('phone')
                    ->searchable()
                    ->copyable(),

                Tables\Columns\TextColumn::make('amount')
                    ->money('KES')
                    ->sortable(),

                Tables\Columns\BadgeColumn::make('status')->colors([
                    'warning' => 'pending',
                    'success' => 'completed',
                    'danger'  => 'failed',
                ]),

                Tables\Columns\TextColumn::make('mpesa_receipt_number')
                    ->label('Receipt')
                    ->placeholder('—')
                    ->copyable()
                    ->fontFamily('mono'),

                Tables\Columns\TextColumn::make('result_desc')
                    ->label('Reason')
                    ->placeholder('—')
                    ->limit(40)
                    ->toggleable(),

                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime('d M H:i')
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options([
                    'pending'   => 'Pending',
                    'completed' => 'Completed',
                    'failed'    => 'Failed',
                ]),

                Tables\Filters\Filter::make('today')
                    ->label('Today')
                    ->query(fn ($query) => $query->whereDate('created_at', today())),

                Tables\Filters\Filter::make('week')
                    ->label('Last 7 days')
                    ->query(fn ($query) => $query->whereBetween('created_at', [now()->subDays(7), now()])),
            ])
            ->actions([
                Tables\Actions\Action::make('verify')
                    ->label('Verify with Safaricom')
                    ->icon('heroicon-o-arrow-path')
                    ->color('primary')
                    ->visible(fn (MpesaTransaction $record) => $record->status === 'pending')
                    ->requiresConfirmation()
                    ->action(function (MpesaTransaction $record) {
                        try {
                            $ok = app(MpesaService::class)
                                ->verifyTransaction($record->checkout_request_id);

                            Notification::make()
                                ->title($ok ? 'Confirmed — payment landed' : 'Still pending or failed')
                                ->body($ok
                                    ? 'The transaction will complete shortly.'
                                    : 'Check the raw payload or contact the customer.')
                                ->{$ok ? 'success' : 'warning'}()
                                ->send();
                        } catch (\Throwable $e) {
                            Notification::make()
                                ->title('Verification failed')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),

                Tables\Actions\Action::make('payload')
                    ->label('Raw payload')
                    ->icon('heroicon-o-code-bracket')
                    ->color('gray')
                    ->modalHeading(fn (MpesaTransaction $record) => 'Payload — ' . $record->checkout_request_id)
                    ->modalContent(fn (MpesaTransaction $record) => view('filament.modals.payload', [
                        'payload' => $record->raw_payload,
                    ]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close'),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMpesaTransactions::route('/'),
        ];
    }
}