<?php

namespace App\Filament\Resources\Subscriptions\Tables;

use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Services\SubscriptionService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class SubscriptionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('user.phone')
                    ->label('Téléphone')
                    ->searchable()
                    ->weight('bold'),
                TextColumn::make('plan.name')
                    ->label('Durée')
                    ->placeholder('Essai gratuit'),
                TextColumn::make('status')
                    ->label('Statut')
                    ->badge()
                    ->formatStateUsing(fn (SubscriptionStatus $state): string => $state->label())
                    ->color(fn (SubscriptionStatus $state): string => $state->color()),
                TextColumn::make('starts_at')
                    ->label('Début')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                TextColumn::make('ends_at')
                    ->label('Fin')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                TextColumn::make('grace_ends_at')
                    ->label('Fin prolongation')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Statut')
                    ->options(collect(SubscriptionStatus::cases())->mapWithKeys(fn (SubscriptionStatus $s) => [$s->value => $s->label()])),
            ])
            ->recordActions([
                Action::make('extend')
                    ->label('Prolonger')
                    ->icon(Heroicon::OutlinedPlusCircle)
                    ->color('info')
                    ->schema([
                        TextInput::make('days')
                            ->label('Nombre de jours à ajouter')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(365)
                            ->default(7)
                            ->required(),
                        TextInput::make('reason')
                            ->label('Motif (optionnel)')
                            ->maxLength(255),
                    ])
                    ->action(function (Subscription $record, array $data): void {
                        app(SubscriptionService::class)->extendByDays(
                            $record,
                            (int) $data['days'],
                            $data['reason'] ?? null,
                        );

                        Notification::make()
                            ->title("Abonnement prolongé de {$data['days']} jour(s)")
                            ->success()
                            ->send();
                    }),
                Action::make('suspend')
                    ->label('Suspendre')
                    ->icon(Heroicon::OutlinedNoSymbol)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (Subscription $record): bool => $record->status !== SubscriptionStatus::Suspended)
                    ->action(function (Subscription $record): void {
                        $record->update(['status' => SubscriptionStatus::Suspended]);

                        Notification::make()
                            ->title('Abonnement suspendu')
                            ->warning()
                            ->send();
                    }),
                EditAction::make(),
            ]);
    }
}
