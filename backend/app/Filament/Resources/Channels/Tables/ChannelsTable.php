<?php

namespace App\Filament\Resources\Channels\Tables;

use App\Enums\ChannelHealthStatus;
use App\Models\AppSetting;
use App\Models\Category;
use App\Models\Channel;
use App\Services\M3u\ChannelHealthService;
use App\Services\M3u\ChannelNumberingService;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class ChannelsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order', 'asc')
            ->columns([
                TextColumn::make('sort_order')
                    ->label('N°')
                    ->badge()
                    ->color('primary')
                    ->formatStateUsing(fn (int $state): string => $state > 0 ? (string) $state : '—')
                    ->sortable(),
                ImageColumn::make('logo')
                    ->label('Logo')
                    ->getStateUsing(fn (Channel $record): ?string => $record->effectiveLogo())
                    ->circular()
                    ->size(32),
                TextColumn::make('display_name')
                    ->label('Chaîne')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->description(fn (Channel $record): ?string => $record->tvg_id),
                TextColumn::make('category.name')
                    ->label('Catégorie')
                    ->badge()
                    ->placeholder('Sans catégorie'),
                TextColumn::make('country')
                    ->label('Pays')
                    ->badge()
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('quality')
                    ->label('Qualité')
                    ->badge()
                    ->color('info')
                    ->placeholder('—'),
                TextColumn::make('health_status')
                    ->label('Flux')
                    ->badge()
                    ->formatStateUsing(fn (ChannelHealthStatus $state): string => $state->label())
                    ->color(fn (ChannelHealthStatus $state): string => $state->color()),
                ToggleColumn::make('is_active')
                    ->label('Active')
                    ->afterStateUpdated(function (Channel $record): void {
                        $record->update(['manual_override' => true]);
                        AppSetting::incrementCatalogVersion();
                    }),
            ])
            ->filters([
                SelectFilter::make('country')
                    ->label('Pays')
                    ->multiple()
                    ->searchable()
                    ->optionsLimit(300)
                    ->options(fn (): array => self::countryOptions()),
                SelectFilter::make('category_id')
                    ->label('Catégorie')
                    ->multiple()
                    ->relationship('category', 'name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('health_status')
                    ->label('État du flux')
                    ->options(collect(ChannelHealthStatus::cases())->mapWithKeys(fn (ChannelHealthStatus $s) => [$s->value => $s->label()])),
                TernaryFilter::make('is_active')
                    ->label('Visibilité')
                    ->trueLabel('Actives uniquement')
                    ->falseLabel('Inactives uniquement'),
            ])
            ->headerActions([
                Action::make('renumber_ci_fr')
                    ->label('Numéroter tout (CI → FR dès n°2)')
                    ->icon(Heroicon::OutlinedHashtag)
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalHeading('Numéroter TOUTES les chaînes (CI puis FR dès n°2) ?')
                    ->modalDescription('La première chaîne CI prendra le numéro 2, suivie de toutes les chaînes CI, puis de toutes les chaînes FR, puis de tous les autres pays.')
                    ->action(function (): void {
                        $count = app(ChannelNumberingService::class)->renumberAllChannels(['CI', 'FR'], 2);

                        Notification::make()
                            ->title("{$count} chaîne(s) numérotée(s) à partir du n°2 (CI puis FR)")
                            ->success()
                            ->send();
                    }),
                Action::make('manage_by_country')
                    ->label('Actions par Pays')
                    ->icon(Heroicon::OutlinedGlobeAlt)
                    ->color('primary')
                    ->schema([
                        Select::make('countries')
                            ->label('Pays concernés')
                            ->multiple()
                            ->searchable()
                            ->optionsLimit(300)
                            ->placeholder('Tapez un pays (ex. France, FR, CI, Sénégal...)')
                            ->options(fn (): array => self::countryOptions())
                            ->required(),
                        Radio::make('operation')
                            ->label('Action à appliquer')
                            ->options([
                                'activate' => 'Activer uniquement ces pays (et garder les autres inchangés)',
                                'keep_only' => 'Garder UNIQUEMENT ces pays actifs (désactiver tous les autres)',
                                'deactivate' => 'Désactiver ces pays',
                                'delete' => 'Retirer (supprimer) définitivement ces pays',
                            ])
                            ->default('keep_only')
                            ->required(),
                    ])
                    ->action(function (array $data): void {
                        $countries = $data['countries'];
                        $op = $data['operation'];

                        if ($op === 'activate') {
                            $n = Channel::whereIn('country', $countries)
                                ->update(['is_active' => true, 'manual_override' => true]);
                            $msg = "{$n} chaîne(s) activée(s) pour : ".implode(', ', $countries);
                        } elseif ($op === 'keep_only') {
                            Channel::query()->update(['is_active' => false, 'manual_override' => true]);
                            $n = Channel::whereIn('country', $countries)
                                ->update(['is_active' => true, 'manual_override' => true]);
                            $msg = "{$n} chaîne(s) gardée(s) active(s) pour : ".implode(', ', $countries).' (tous les autres pays désactivés).';
                        } elseif ($op === 'deactivate') {
                            $n = Channel::whereIn('country', $countries)
                                ->update(['is_active' => false, 'manual_override' => true]);
                            $msg = "{$n} chaîne(s) désactivée(s) pour : ".implode(', ', $countries);
                        } else {
                            $n = Channel::whereIn('country', $countries)->delete();
                            $msg = "{$n} chaîne(s) supprimée(s) pour : ".implode(', ', $countries);
                        }

                        AppSetting::incrementCatalogVersion();

                        Notification::make()
                            ->title('Action par pays terminée')
                            ->body($msg)
                            ->success()
                            ->send();
                    }),
                Action::make('batch_healthcheck')
                    ->label('Tester flux (lot)')
                    ->icon(Heroicon::OutlinedSignal)
                    ->color('info')
                    ->schema([
                        Select::make('country')
                            ->label('Limiter à un pays (optionnel)')
                            ->searchable()
                            ->optionsLimit(300)
                            ->options(fn (): array => self::countryOptions()),
                        TextInput::make('limit')
                            ->label('Nombre de chaînes à tester')
                            ->helperText('Recommandé : 20 à 50 à la fois pour un résultat rapide.')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(100)
                            ->default(30)
                            ->required(),
                    ])
                    ->action(function (array $data): void {
                        @set_time_limit(300);

                        $channels = Channel::active()
                            ->when(filled($data['country'] ?? null), fn ($q) => $q->where('country', $data['country']))
                            ->orderByRaw("CASE WHEN health_status = 'unknown' THEN 0 ELSE 1 END")
                            ->orderBy('last_checked_at')
                            ->limit((int) $data['limit'])
                            ->get();

                        $service = app(ChannelHealthService::class);
                        $online = 0;
                        $offline = 0;

                        foreach ($channels as $channel) {
                            if ($service->check($channel) === ChannelHealthStatus::Online) {
                                $online++;
                            } else {
                                $offline++;
                            }
                        }

                        Notification::make()
                            ->title("Test terminé sur {$channels->count()} chaîne(s)")
                            ->body("{$online} en ligne · {$offline} hors ligne.")
                            ->success()
                            ->send();
                    }),
                Action::make('cleanup_offline')
                    ->label('Retirer hors ligne')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->schema([
                        Radio::make('mode')
                            ->label('Que faire des chaînes marquées « Hors ligne » ?')
                            ->options([
                                'deactivate' => 'Désactiver (masquer aux clients, conservées en base)',
                                'delete' => 'Supprimer définitivement de la base',
                            ])
                            ->default('deactivate')
                            ->required(),
                    ])
                    ->action(function (array $data): void {
                        $query = Channel::where('health_status', ChannelHealthStatus::Offline);

                        if ($data['mode'] === 'delete') {
                            $count = $query->delete();
                            $msg = "{$count} chaîne(s) hors ligne supprimée(s).";
                        } else {
                            $count = $query->update(['is_active' => false, 'manual_override' => true]);
                            $msg = "{$count} chaîne(s) hors ligne désactivée(s).";
                        }

                        AppSetting::incrementCatalogVersion();

                        Notification::make()
                            ->title($msg)
                            ->warning()
                            ->send();
                    }),
                Action::make('deactivate_all_channels')
                    ->label('Tout désactiver')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->color('gray')
                    ->requiresConfirmation()
                    ->modalHeading('Désactiver toutes les chaînes ?')
                    ->action(function (): void {
                        $count = Channel::query()->update(['is_active' => false, 'manual_override' => true]);
                        AppSetting::incrementCatalogVersion();

                        Notification::make()
                            ->title("{$count} chaîne(s) désactivée(s)")
                            ->warning()
                            ->send();
                    }),
            ])
            ->recordActions([
                Action::make('check_health')
                    ->label('Tester')
                    ->icon(Heroicon::OutlinedSignal)
                    ->color('info')
                    ->action(function (Channel $record): void {
                        $status = app(ChannelHealthService::class)->check($record);

                        Notification::make()
                            ->title("Flux « {$record->display_name} » : {$status->label()}")
                            ->color($status->color())
                            ->send();
                    }),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('activate')
                        ->label('Activer la sélection')
                        ->icon(Heroicon::OutlinedCheckCircle)
                        ->color('success')
                        ->action(function (Collection $records): void {
                            Channel::whereIn('id', $records->pluck('id'))
                                ->update(['is_active' => true, 'manual_override' => true]);
                            AppSetting::incrementCatalogVersion();
                        }),
                    BulkAction::make('deactivate')
                        ->label('Désactiver la sélection')
                        ->icon(Heroicon::OutlinedXCircle)
                        ->color('danger')
                        ->action(function (Collection $records): void {
                            Channel::whereIn('id', $records->pluck('id'))
                                ->update(['is_active' => false, 'manual_override' => true]);
                            AppSetting::incrementCatalogVersion();
                        }),
                    BulkAction::make('move_category')
                        ->label('Changer de catégorie')
                        ->icon(Heroicon::OutlinedFolder)
                        ->schema([
                            Select::make('category_id')
                                ->label('Nouvelle catégorie')
                                ->options(fn () => Category::orderBy('name')->pluck('name', 'id'))
                                ->required(),
                        ])
                        ->action(function (Collection $records, array $data): void {
                            Channel::whereIn('id', $records->pluck('id'))->update([
                                'category_id' => $data['category_id'],
                                'manual_override' => true,
                            ]);
                            AppSetting::incrementCatalogVersion();
                        }),
                    BulkAction::make('bulk_check_health')
                        ->label('Tester la santé des flux')
                        ->icon(Heroicon::OutlinedSignal)
                        ->action(function (Collection $records): void {
                            @set_time_limit(300);
                            $service = app(ChannelHealthService::class);
                            $online = 0;
                            foreach ($records as $channel) {
                                if ($service->check($channel) === ChannelHealthStatus::Online) {
                                    $online++;
                                }
                            }
                            Notification::make()
                                ->title("Test terminé : {$online}/{$records->count()} flux en ligne")
                                ->success()
                                ->send();
                        }),
                    DeleteBulkAction::make()
                        ->label('Supprimer la sélection')
                        ->after(fn () => AppSetting::incrementCatalogVersion()),
                ]),
            ]);
    }

    /**
     * Retourne tous les pays présents en base au format "FR — France (261)" (recherche par code ou nom français).
     *
     * @return array<string, string>
     */
    private static function countryOptions(): array
    {
        $rows = Channel::query()
            ->whereNotNull('country')
            ->selectRaw('country, COUNT(*) as total')
            ->groupBy('country')
            ->orderBy('country')
            ->get();

        $options = [];
        foreach ($rows as $row) {
            $code = strtoupper((string) $row->country);
            $name = class_exists(\Locale::class)
                ? (\Locale::getDisplayRegion('-'.$code, 'fr') ?: $code)
                : $code;
            $options[$code] = "{$code} — {$name} ({$row->total})";
        }

        return $options;
    }
}
