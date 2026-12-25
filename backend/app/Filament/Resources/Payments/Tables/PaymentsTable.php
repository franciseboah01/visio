<?php

namespace App\Filament\Resources\Payments\Tables;

use App\Enums\PaymentStatus;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class PaymentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('user.phone')
                    ->label('Client')
                    ->searchable()
                    ->weight('bold'),
                TextColumn::make('plan.name')
                    ->label('Durée'),
                TextColumn::make('amount_fcfa')
                    ->label('Montant')
                    ->formatStateUsing(fn (int $state): string => number_format($state, 0, ',', ' ').' FCFA')
                    ->sortable(),
                TextColumn::make('provider')
                    ->label('Mode')
                    ->badge(),
                TextColumn::make('provider_reference')
                    ->label('Référence')
                    ->placeholder('—')
                    ->searchable(),
                TextColumn::make('status')
                    ->label('Statut')
                    ->badge()
                    ->formatStateUsing(fn (PaymentStatus $state): string => $state->label())
                    ->color(fn (PaymentStatus $state): string => $state->color()),
                TextColumn::make('paid_at')
                    ->label('Payé le')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('—')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Statut')
                    ->options(collect(PaymentStatus::cases())->mapWithKeys(fn (PaymentStatus $s) => [$s->value => $s->label()])),
            ]);
    }
}
