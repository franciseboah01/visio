<?php

namespace App\Filament\Resources\UserDevices\Tables;

use App\Enums\DevicePlatform;
use App\Models\UserDevice;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class UserDevicesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('last_seen_at', 'desc')
            ->columns([
                TextColumn::make('user.phone')
                    ->label('Client')
                    ->searchable()
                    ->weight('bold'),
                TextColumn::make('device_name')
                    ->label('Appareil')
                    ->searchable(),
                TextColumn::make('platform')
                    ->label('Plateforme')
                    ->badge()
                    ->formatStateUsing(fn (DevicePlatform $state): string => $state->label()),
                TextColumn::make('app_version')
                    ->label('Version')
                    ->placeholder('—'),
                TextColumn::make('ip_address')
                    ->label('IP')
                    ->placeholder('—'),
                TextColumn::make('last_seen_at')
                    ->label('Dernière activité')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('revoked_at')
                    ->label('Statut')
                    ->badge()
                    ->formatStateUsing(fn ($state): string => $state === null ? 'Connecté' : 'Déconnecté')
                    ->color(fn ($state): string => $state === null ? 'success' : 'gray'),
            ])
            ->filters([
                TernaryFilter::make('active')
                    ->label('Statut')
                    ->placeholder('Tous')
                    ->trueLabel('Connectés uniquement')
                    ->falseLabel('Déconnectés uniquement')
                    ->queries(
                        true: fn ($query) => $query->whereNull('revoked_at'),
                        false: fn ($query) => $query->whereNotNull('revoked_at'),
                    ),
            ])
            ->recordActions([
                Action::make('revoke')
                    ->label('Déconnecter')
                    ->icon(Heroicon::OutlinedArrowRightOnRectangle)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (UserDevice $record): bool => $record->isActive())
                    ->action(function (UserDevice $record): void {
                        $record->revoke();

                        Notification::make()
                            ->title("Appareil « {$record->device_name} » déconnecté")
                            ->success()
                            ->send();
                    }),
            ]);
    }
}
