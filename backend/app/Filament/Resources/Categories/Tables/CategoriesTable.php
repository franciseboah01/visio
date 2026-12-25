<?php

namespace App\Filament\Resources\Categories\Tables;

use App\Models\AppSetting;
use App\Models\Category;
use App\Models\Channel;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class CategoriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount(['channels', 'activeChannels']))
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('sort_order')
                    ->label('#')
                    ->sortable(),
                TextColumn::make('name')
                    ->label('Catégorie')
                    ->searchable()
                    ->weight('bold'),
                TextColumn::make('source_group_name')
                    ->label('Source M3U')
                    ->placeholder('Manuelle')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('active_channels_count')
                    ->label('Chaînes actives')
                    ->alignCenter()
                    ->sortable(),
                TextColumn::make('channels_count')
                    ->label('Total')
                    ->alignCenter(),
                ToggleColumn::make('is_visible')
                    ->label('Visible')
                    ->afterStateUpdated(fn () => AppSetting::incrementCatalogVersion()),
                ToggleColumn::make('is_adult')
                    ->label('Parental')
                    ->afterStateUpdated(fn () => AppSetting::incrementCatalogVersion()),
            ])
            ->filters([
                TernaryFilter::make('is_visible')
                    ->label('Visibilité')
                    ->trueLabel('Visibles uniquement')
                    ->falseLabel('Masquées uniquement'),
                TernaryFilter::make('is_adult')
                    ->label('Contrôle parental')
                    ->trueLabel('Protégées (PIN)')
                    ->falseLabel('Tout public'),
            ])
            ->headerActions([
                Action::make('show_all')
                    ->label('Tout afficher')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('success')
                    ->requiresConfirmation()
                    ->action(function (): void {
                        $count = Category::query()->update(['is_visible' => true]);
                        AppSetting::incrementCatalogVersion();

                        Notification::make()
                            ->title("{$count} catégorie(s) rendue(s) visible(s)")
                            ->success()
                            ->send();
                    }),
                Action::make('hide_all')
                    ->label('Tout masquer')
                    ->icon(Heroicon::OutlinedEyeSlash)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Masquer toutes les catégories ?')
                    ->modalDescription('Pratique pour tout masquer puis ne réactiver que les catégories que vous souhaitez afficher aux clients.')
                    ->action(function (): void {
                        $count = Category::query()->update(['is_visible' => false]);
                        AppSetting::incrementCatalogVersion();

                        Notification::make()
                            ->title("{$count} catégorie(s) masquée(s)")
                            ->warning()
                            ->send();
                    }),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('bulk_show')
                        ->label('Afficher la sélection')
                        ->icon(Heroicon::OutlinedEye)
                        ->color('success')
                        ->action(function (Collection $records): void {
                            Category::whereIn('id', $records->pluck('id'))->update(['is_visible' => true]);
                            AppSetting::incrementCatalogVersion();

                            Notification::make()
                                ->title("{$records->count()} catégorie(s) affichée(s)")
                                ->success()
                                ->send();
                        }),
                    BulkAction::make('bulk_hide')
                        ->label('Masquer la sélection')
                        ->icon(Heroicon::OutlinedEyeSlash)
                        ->color('danger')
                        ->action(function (Collection $records): void {
                            Category::whereIn('id', $records->pluck('id'))->update(['is_visible' => false]);
                            AppSetting::incrementCatalogVersion();

                            Notification::make()
                                ->title("{$records->count()} catégorie(s) masquée(s)")
                                ->warning()
                                ->send();
                        }),
                    BulkAction::make('bulk_enable_channels')
                        ->label('Activer toutes les chaînes de ces catégories')
                        ->icon(Heroicon::OutlinedCheckCircle)
                        ->color('success')
                        ->action(function (Collection $records): void {
                            $updated = Channel::whereIn('category_id', $records->pluck('id'))
                                ->update(['is_active' => true, 'manual_override' => true]);
                            AppSetting::incrementCatalogVersion();

                            Notification::make()
                                ->title("{$updated} chaîne(s) activée(s)")
                                ->success()
                                ->send();
                        }),
                    BulkAction::make('bulk_disable_channels')
                        ->label('Désactiver toutes les chaînes de ces catégories')
                        ->icon(Heroicon::OutlinedXCircle)
                        ->color('warning')
                        ->action(function (Collection $records): void {
                            $updated = Channel::whereIn('category_id', $records->pluck('id'))
                                ->update(['is_active' => false, 'manual_override' => true]);
                            AppSetting::incrementCatalogVersion();

                            Notification::make()
                                ->title("{$updated} chaîne(s) désactivée(s)")
                                ->warning()
                                ->send();
                        }),
                    BulkAction::make('bulk_parental_on')
                        ->label('Activer contrôle parental')
                        ->icon(Heroicon::OutlinedLockClosed)
                        ->action(function (Collection $records): void {
                            Category::whereIn('id', $records->pluck('id'))->update(['is_adult' => true]);
                            AppSetting::incrementCatalogVersion();
                        }),
                    BulkAction::make('bulk_parental_off')
                        ->label('Désactiver contrôle parental')
                        ->icon(Heroicon::OutlinedLockOpen)
                        ->action(function (Collection $records): void {
                            Category::whereIn('id', $records->pluck('id'))->update(['is_adult' => false]);
                            AppSetting::incrementCatalogVersion();
                        }),
                ]),
            ]);
    }
}
