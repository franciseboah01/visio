<?php

namespace App\Filament\Resources\Categories\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class CategoryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Catégorie TV')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('Nom affiché')
                            ->required()
                            ->maxLength(120),
                        TextInput::make('slug')
                            ->label('Slug')
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->maxLength(140),
                        TextInput::make('source_group_name')
                            ->label('Nom group-title M3U source')
                            ->maxLength(191)
                            ->disabled(fn (string $operation): bool => $operation === 'edit'),
                        TextInput::make('sort_order')
                            ->label("Ordre d'affichage")
                            ->numeric()
                            ->default(0)
                            ->required(),
                        Toggle::make('is_visible')
                            ->label('Visible aux clients')
                            ->default(true),
                        Toggle::make('is_adult')
                            ->label('Contrôle parental (PIN requis)')
                            ->default(false),
                    ]),
            ]);
    }
}
