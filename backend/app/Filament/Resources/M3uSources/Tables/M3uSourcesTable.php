<?php

namespace App\Filament\Resources\M3uSources\Tables;

use App\Enums\SyncStatus;
use App\Models\M3uSource;
use App\Services\Epg\EpgSyncService;
use App\Services\M3u\M3uSyncService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Throwable;

class M3uSourcesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount(['channels', 'filterRules']))
            ->columns([
                TextColumn::make('name')
                    ->label('Source')
                    ->weight('bold')
                    ->description(fn (M3uSource $record): string => $record->url),
                TextColumn::make('filter_rules_count')
                    ->label('Règles')
                    ->alignCenter(),
                TextColumn::make('channels_count')
                    ->label('Chaînes')
                    ->alignCenter(),
                IconColumn::make('exclude_geo_blocked')
                    ->label('Sans Geo-block')
                    ->boolean(),
                TextColumn::make('last_sync_status')
                    ->label('Dernière sync')
                    ->badge()
                    ->placeholder('Jamais')
                    ->formatStateUsing(fn (?SyncStatus $state): string => $state?->label() ?? 'Jamais')
                    ->color(fn (?SyncStatus $state): string => $state?->color() ?? 'gray'),
                TextColumn::make('last_synced_at')
                    ->label('Date')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('—'),
            ])
            ->recordActions([
                Action::make('sync_m3u')
                    ->label('Sync M3U')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->color('primary')
                    ->requiresConfirmation()
                    ->modalHeading('Lancer la synchronisation M3U ?')
                    ->modalDescription("Télécharge le fichier M3U, applique vos règles de filtrage et met à jour les chaînes sans écraser vos modifications manuelles.")
                    ->action(function (M3uSource $record): void {
                        try {
                            $log = app(M3uSyncService::class)->sync($record);
                            Notification::make()
                                ->title('Synchronisation M3U terminée')
                                ->body($log->message)
                                ->success()
                                ->send();
                        } catch (Throwable $e) {
                            Notification::make()
                                ->title('Erreur lors de la synchronisation M3U')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
                Action::make('sync_epg')
                    ->label('Sync EPG')
                    ->icon(Heroicon::OutlinedCalendarDays)
                    ->color('info')
                    ->visible(fn (M3uSource $record): bool => filled($record->epg_url))
                    ->action(function (M3uSource $record): void {
                        try {
                            $res = app(EpgSyncService::class)->sync($record);
                            Notification::make()
                                ->title('EPG synchronisé')
                                ->body("{$res['imported']} programme(s) importé(s), {$res['purged']} purgé(s).")
                                ->success()
                                ->send();
                        } catch (Throwable $e) {
                            Notification::make()
                                ->title('Erreur EPG')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
                EditAction::make(),
            ]);
    }
}
