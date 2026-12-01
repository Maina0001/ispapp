<?php

namespace App\Filament\Resources;

use App\Filament\Resources\VoucherResource\Pages;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Modules\Billing\Models\Voucher;
use Modules\Billing\Services\VoucherService;
use Modules\Network\Models\ServicePlan;

class VoucherResource extends Resource
{
protected static ?string $model = Voucher::class;
protected static ?string $navigationIcon  = 'heroicon-o-ticket';
protected static ?string $navigationGroup = 'Sales';
protected static ?string $navigationLabel = 'Vouchers';
protected static ?int    $navigationSort  = 20;

protected static ?string $modelLabel       = 'Voucher';
protected static ?string $pluralModelLabel = 'Vouchers';
protected static ?string $recordTitleAttribute = 'code';  // used in search & modals
    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make()->schema([
                Forms\Components\Select::make('plan_id')
                    ->label('Plan')
                    ->options(ServicePlan::where('is_public', true)->pluck('name', 'id'))
                    ->required()
                    ->searchable()
                    ->reactive()
                    ->afterStateUpdated(fn ($state, Forms\Set $set) => $set(
                        'price',
                        ServicePlan::find($state)?->price ?? 0
                    )),

                Forms\Components\TextInput::make('price')
                    ->required()
                    ->numeric()
                    ->prefix('Ksh'),

                Forms\Components\TextInput::make('code')
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->default(fn () => Voucher::generateCode()),

                Forms\Components\DateTimePicker::make('expires_at')
                    ->label('Voucher expires at')
                    ->helperText('Optional. Leave blank for no expiry.'),

                Forms\Components\Hidden::make('tenant_id')->default(fn () => auth()->user()->tenant_id ?? 1),
                Forms\Components\Hidden::make('status')->default('unused'),
            ])->columns(2),
        ]);
    }
public static function table(Table $table): Table
{
    return $table
        ->columns([
            Tables\Columns\TextColumn::make('code')
                ->searchable()
                ->copyable()
                ->copyMessage('Code copied')
                ->fontFamily('mono')
                ->weight('bold')
                ->size('lg'),

            Tables\Columns\TextColumn::make('plan.name')
                ->label('Plan')
                ->sortable()
                ->searchable(),

            Tables\Columns\TextColumn::make('price')
                ->money('KES')
                ->sortable(),

            Tables\Columns\BadgeColumn::make('status')
                ->colors([
                    'success' => 'unused',
                    'gray'    => 'redeemed',
                    'danger'  => 'expired',
                ])
                ->sortable(),

            Tables\Columns\TextColumn::make('redeemed_by_mac')
                ->label('Redeemed by')
                ->placeholder('—')
                ->copyable()
                ->fontFamily('mono')
                ->toggleable(),

            Tables\Columns\TextColumn::make('redeemed_at')
                ->label('Redeemed at')
                ->dateTime('d M Y H:i')
                ->placeholder('—')
                ->sortable()
                ->toggleable(),

            Tables\Columns\TextColumn::make('expires_at')
                ->label('Expires at')
                ->dateTime('d M Y')
                ->placeholder('No expiry')
                ->sortable()
                ->toggleable(),

            Tables\Columns\TextColumn::make('batch_reference')
                ->label('Batch')
                ->placeholder('—')
                ->toggleable(),

            Tables\Columns\TextColumn::make('created_at')
                ->dateTime()
                ->sortable()
                ->toggleable(isToggledHiddenByDefault: true),
        ])
        ->filters([
            Tables\Filters\SelectFilter::make('status')->options([
                'unused'   => 'Unused',
                'redeemed' => 'Redeemed',
                'expired'  => 'Expired',
            ]),

            Tables\Filters\SelectFilter::make('plan_id')
                ->label('Plan')
                ->options(ServicePlan::pluck('name', 'id'))
                ->searchable(),

            Tables\Filters\Filter::make('batch')
                ->label('Batch reference')
                ->form([
                    Forms\Components\TextInput::make('batch_reference')
                        ->placeholder('e.g. NOV-2026'),
                ])
                ->query(fn ($query, array $data) => $data['batch_reference']
                    ? $query->where('batch_reference', 'like', '%' . $data['batch_reference'] . '%')
                    : $query),

            Tables\Filters\Filter::make('expiring_soon')
                ->label('Expiring in 7 days')
                ->query(fn ($query) => $query
                    ->where('status', 'unused')
                    ->whereNotNull('expires_at')
                    ->whereBetween('expires_at', [now(), now()->addDays(7)])),
        ])
        ->actions([
            Tables\Actions\EditAction::make()
                ->visible(fn (Voucher $v) => $v->status === 'unused'),

            Tables\Actions\Action::make('print')
                ->label('Print')
                ->icon('heroicon-o-printer')
                ->url(fn (Voucher $v) => route('admin.vouchers.print', $v->id))
                ->openUrlInNewTab(),

            Tables\Actions\DeleteAction::make()
                ->visible(fn (Voucher $v) => $v->status === 'unused'),
        ])
        ->headerActions([
            Tables\Actions\Action::make('generate_batch')
                ->label('Generate batch')
                ->icon('heroicon-o-sparkles')
                ->color('success')
                ->form([
                    Forms\Components\Select::make('plan_id')
                        ->label('Plan')
                        ->options(ServicePlan::where('is_public', true)->pluck('name', 'id'))
                        ->required(),

                    Forms\Components\TextInput::make('count')
                        ->label('How many?')
                        ->numeric()
                        ->default(10)
                        ->required()
                        ->minValue(1)
                        ->maxValue(500),

                    Forms\Components\TextInput::make('batch_reference')
                        ->label('Batch label')
                        ->placeholder('e.g. NOV-2026')
                        ->maxLength(64),

                    Forms\Components\DateTimePicker::make('expires_at')
                        ->label('Vouchers expire at')
                        ->helperText('Optional.'),
                ])
                ->action(function (array $data) {
                    $codes = app(VoucherService::class)->generateBatch(
                        planId:    $data['plan_id'],
                        count:     (int) $data['count'],
                        tenantId:  auth()->user()->tenant_id ?? 1,
                        batchRef:  $data['batch_reference'] ?? null,
                        expiresAt: $data['expires_at'] ?? null,
                        userId:    auth()->id(),
                    );

                    Notification::make()
                        ->title("Generated " . count($codes) . " vouchers")
                        ->body("Plan: " . ServicePlan::find($data['plan_id'])?->name)
                        ->success()
                        ->persistent()
                        ->send();
                }),

            Tables\Actions\Action::make('print_unused_batch')
                ->label('Print unused vouchers')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->form([
                    Forms\Components\TextInput::make('batch')
                        ->label('Batch reference')
                        ->placeholder('Leave blank for ALL unused')
                        ->maxLength(64),
                ])
                ->action(function (array $data) {
                    $url = route('admin.vouchers.print.batch', [
                        'batch' => $data['batch'] ?? null,
                    ]);
                    return redirect()->away($url);
                })
                ->openUrlInNewTab(),
        ])
        ->defaultSort('created_at', 'desc');
}


    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListVouchers::route('/'),
            'create' => Pages\CreateVoucher::route('/create'),
            'edit'   => Pages\EditVoucher::route('/{record}/edit'),
        ];
    }
}
