<?php

namespace App\Filament\Resources\Subscriptions\Schemas;

use App\Enums\SubscriptionStatus;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class SubscriptionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Détails de l\'abonnement')
                    ->columns(2)
                    ->schema([
                        Select::make('user_id')
                            ->label('Client')
                            ->relationship('user', 'phone')
                            ->searchable()
                            ->preload()
                            ->required(),
                        Select::make('plan_id')
                            ->label('Formule / Durée')
                            ->relationship('plan', 'name')
                            ->nullable(),
                        Select::make('status')
                            ->label('Statut')
                            ->options(collect(SubscriptionStatus::cases())->mapWithKeys(fn (SubscriptionStatus $s) => [$s->value => $s->label()]))
                            ->required(),
                        DateTimePicker::make('starts_at')
                            ->label('Début')
                            ->required(),
                        DateTimePicker::make('ends_at')
                            ->label('Fin')
                            ->required(),
                        DateTimePicker::make('grace_ends_at')
                            ->label('Fin de prolongation (grâce)')
                            ->nullable(),
                        Textarea::make('notes')
                            ->label('Notes')
                            ->columnSpanFull()
                            ->rows(3),
                    ]),
            ]);
    }
}
