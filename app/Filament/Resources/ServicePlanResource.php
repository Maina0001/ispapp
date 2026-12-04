<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ServicePlanResource\Pages;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Modules\Network\Models\ServicePlan;

class ServicePlanResource extends Resource
{
    protected static ?string $model = ServicePlan::class;
    protected static ?string $navigationIcon       = 'heroicon-o-wifi';
    protected static ?string $navigationGroup      = 'Network';
    protected static ?string $navigationLabel      = 'Internet Plans';
    protected static ?string $modelLabel           = 'Plan';
    protected static ?string $pluralModelLabel     = 'Plans';
    protected static ?string $recordTitleAttribute = 'name';
    protected static ?int    $navigationSort       = 10;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Plan Details')->schema([
                Forms\Components\TextInput::make('name')
                    ->required()
                    ->maxLength(100)
                    ->placeholder('e.g. Daily 5Mbps, 3-Hour Gaming'),

                Forms\Components\TextInput::make('price')
                    ->required()
                    ->numeric()
                    ->prefix('Ksh')
                    ->step(0.01),

                Forms\Components\TextInput::make('duration_minutes')
                    ->required()
                    ->numeric()
                    ->suffix('minutes')
                    ->helperText('60 = 1h, 1440 = 1d, 43200 = 30d'),

                Forms\Components\TextInput::make('bandwidth_limit')
                    ->required()
                    ->placeholder('10M/10M')
                    ->helperText('MikroTik rate-limit format: download/upload'),

                Forms\Components\Toggle::make('is_public')
                    ->label('Visible on portal')
                    ->default(true)
                    ->helperText('Uncheck to retire this plan. Existing subscribers keep it.'),

                Forms\Components\Hidden::make('tenant_id')
                    ->default(fn () => auth()->user()->tenant_id ?? 1),
            ])->columns(2),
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

                Tables\Columns\TextColumn::make('price')
                    ->money('KES')
                    ->sortable(),

                Tables\Columns\TextColumn::make('duration_minutes')
                    ->label('Duration')
                    ->formatStateUsing(function ($state) {
                        if ($state >= 43200) return round($state / 43200, 1) . ' mo';
                        if ($state >= 1440)  return round($state / 1440, 1) . ' d';
                        if ($state >= 60)    return round($state / 60, 1) . ' h';
                        return $state . ' min';
                    })
                    ->sortable(),

                Tables\Columns\TextColumn::make('bandwidth_limit')
                    ->label('Bandwidth'),

                Tables\Columns\IconColumn::make('is_public')
                    ->boolean()
                    ->label('Public'),

                Tables\Columns\TextColumn::make('active_subscriptions_count')
                    ->label('Active subs')
                    ->getStateUsing(fn (ServicePlan $p) => \Modules\Billing\Models\Subscription::where('plan_id', $p->id)
                        ->where('status', 'active')
                        ->count()),

                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('is_public')
                    ->label('Visibility')
                    ->trueLabel('Public only')
                    ->falseLabel('Hidden only'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),

                Tables\Actions\Action::make('toggle_visibility')
                    ->label(fn (ServicePlan $record) => $record->is_public ? 'Hide' : 'Publish')
                    ->icon(fn (ServicePlan $record) => $record->is_public ? 'heroicon-o-eye-slash' : 'heroicon-o-eye')
                    ->color('gray')
                    ->requiresConfirmation()
                    ->action(function (ServicePlan $record) {
                        $record->update(['is_public' => ! $record->is_public]);
                        Notification::make()
                            ->title($record->is_public ? 'Plan published' : 'Plan hidden')
                            ->success()
                            ->send();
                    }),

                Tables\Actions\DeleteAction::make()
                    ->before(function (ServicePlan $record, Tables\Actions\DeleteAction $action) {
                        $count = \Modules\Billing\Models\Subscription::where('plan_id', $record->id)
                            ->where('status', 'active')
                            ->count();

                        if ($count > 0) {
                            Notification::make()
                                ->title("Cannot delete: {$count} active subscriptions use this plan.")
                                ->body('Hide the plan instead so existing customers keep access.')
                                ->danger()
                                ->send();
                            $action->halt();
                        }
                    }),
            ])
            ->defaultSort('price');
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListServicePlans::route('/'),
            'create' => Pages\CreateServicePlan::route('/create'),
            'edit'   => Pages\EditServicePlan::route('/{record}/edit'),
        ];
    }
}