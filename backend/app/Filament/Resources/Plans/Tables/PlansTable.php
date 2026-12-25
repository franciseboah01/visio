<?php

namespace App\Filament\Resources\Plans\Tables;

use App\Models\Plan;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PlansTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('sort_order')
                    ->label('#')
                    ->sortable(),
                TextColumn::make('name')
                    ->label('Formule')
                    ->searchable()
                    ->weight('bold'),
                TextColumn::make('code')
                    ->label('Code')
                    ->badge(),
                TextColumn::make('duration_days')
                    ->label('Durée')
                    ->suffix(' jours')
                    ->sortable(),
                TextColumn::make('price_fcfa')
                    ->label('Tarif')
                    ->formatStateUsing(fn (Plan $record): string => $record->formattedPrice())
                    ->sortable(),
                IconColumn::make('is_active')
                    ->label('Actif')
                    ->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
