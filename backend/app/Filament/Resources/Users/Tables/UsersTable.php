<?php

namespace App\Filament\Resources\Users\Tables;

use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Models\AppSetting;
use App\Models\Plan;
use App\Models\User;
use App\Services\SubscriptionService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('latestSubscription')->withCount('activeDevices'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('phone')
                    ->label('Téléphone')
                    ->searchable()
                    ->copyable()
                    ->weight('bold'),
                TextColumn::make('name')
                    ->label('Nom')
                    ->searchable()
                    ->placeholder('—'),
                TextColumn::make('role')
                    ->label('Rôle')
                    ->badge()
                    ->formatStateUsing(fn (UserRole $state): string => $state->label())
                    ->color(fn (UserRole $state): string => $state === UserRole::Admin ? 'danger' : 'gray'),
                TextColumn::make('latestSubscription.status')
                    ->label('Abonnement')
                    ->badge()
                    ->placeholder('Aucun')
                    ->formatStateUsing(fn (?SubscriptionStatus $state): string => $state?->label() ?? 'Aucun')
                    ->color(fn (?SubscriptionStatus $state): string => $state?->color() ?? 'gray'),
                TextColumn::make('latestSubscription.ends_at')
                    ->label('Fin')
                    ->dateTime('d/m/Y')
                    ->placeholder('—'),
                TextColumn::make('active_devices_count')
                    ->label('Appareils')
                    ->suffix(fn (): string => ' / '.AppSetting::maxDevicesPerUser())
                    ->alignCenter(),
                IconColumn::make('is_active')
                    ->label('Actif')
                    ->boolean(),
                TextColumn::make('created_at')
                    ->label('Inscrit le')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('role')
                    ->label('Rôle')
                    ->options(collect(UserRole::cases())->mapWithKeys(fn (UserRole $r) => [$r->value => $r->label()])),
            ])
            ->recordActions([
                Action::make('activate_plan')
                    ->label('Activer')
                    ->icon(Heroicon::OutlinedCheckBadge)
                    ->color('success')
                    ->schema([
                        Select::make('plan_id')
                            ->label('Durée')
                            ->options(fn () => Plan::where('is_active', true)
                                ->orderBy('sort_order')
                                ->get()
                                ->mapWithKeys(fn (Plan $p) => [$p->id => "{$p->name} — {$p->formattedPrice()} ({$p->duration_days}j)"]))
                            ->required(),
                        TextInput::make('provider_reference')
                            ->label('Référence paiement (optionnel)')
                            ->maxLength(191),
                        Textarea::make('notes')
                            ->label('Note interne')
                            ->rows(2),
                    ])
                    ->action(function (User $record, array $data): void {
                        $plan = Plan::findOrFail($data['plan_id']);
                        app(SubscriptionService::class)->activatePlan(
                            user: $record,
                            plan: $plan,
                            activatedBy: auth()->user(),
                            provider: 'manual',
                            providerReference: $data['provider_reference'] ?? null,
                            notes: $data['notes'] ?? null,
                        );

                        Notification::make()
                            ->title("Abonnement {$plan->name} activé pour {$record->phone}")
                            ->success()
                            ->send();
                    }),
                Action::make('revoke_devices')
                    ->label('Déconnecter')
                    ->icon(Heroicon::OutlinedDevicePhoneMobile)
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalHeading('Déconnecter tous les appareils ?')
                    ->action(function (User $record): void {
                        $record->activeDevices()->get()->each->revoke();

                        Notification::make()
                            ->title('Tous les appareils ont été déconnectés')
                            ->success()
                            ->send();
                    }),
                EditAction::make(),
            ]);
    }
}
