<?php

namespace App\Filament\Resources\Plans\Schemas;

use App\Enums\PlanCode;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PlanForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make("Configuration du tarif")
                    ->columns(2)
                    ->schema([
                        Select::make('code')
                            ->label('Périodicité')
                            ->options(collect(PlanCode::cases())->mapWithKeys(fn (PlanCode $c) => [$c->value => $c->label()]))
                            ->required()
                            ->unique(ignoreRecord: true),
                        TextInput::make('name')
                            ->label('Libellé affiché')
                            ->required()
                            ->maxLength(100),
                        TextInput::make('duration_days')
                            ->label('Durée (jours)')
                            ->numeric()
                            ->minValue(1)
                            ->required(),
                        TextInput::make('price_fcfa')
                            ->label('Tarif (FCFA)')
                            ->numeric()
                            ->minValue(0)
                            ->suffix('FCFA')
                            ->required(),
                        TextInput::make('sort_order')
                            ->label("Ordre d'affichage")
                            ->numeric()
                            ->default(0)
                            ->required(),
                        Toggle::make('is_active')
                            ->label('Actif')
                            ->default(true),
                    ]),
            ]);
    }
}
