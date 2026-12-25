<?php

namespace App\Filament\Resources\M3uFilterRules\Tables;

use App\Enums\FilterRuleField;
use App\Enums\FilterRuleOperator;
use App\Enums\FilterRuleType;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class M3uFilterRulesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('priority')
            ->columns([
                TextColumn::make('rule_type')
                    ->label('Type')
                    ->badge()
                    ->formatStateUsing(fn (FilterRuleType $state): string => $state->label())
                    ->color(fn (FilterRuleType $state): string => $state->color()),
                TextColumn::make('field')
                    ->label('Champ')
                    ->formatStateUsing(fn (FilterRuleField $state): string => $state->label()),
                TextColumn::make('operator')
                    ->label('Opérateur')
                    ->formatStateUsing(fn (FilterRuleOperator $state): string => $state->label()),
                TextColumn::make('value')
                    ->label('Valeur')
                    ->searchable()
                    ->weight('bold'),
                ToggleColumn::make('is_active')
                    ->label('Active'),
            ])
            ->filters([
                SelectFilter::make('rule_type')
                    ->label('Type')
                    ->options(collect(FilterRuleType::cases())->mapWithKeys(fn (FilterRuleType $t) => [$t->value => $t->label()])),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
