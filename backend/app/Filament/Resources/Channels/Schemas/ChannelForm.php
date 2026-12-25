<?php

namespace App\Filament\Resources\Channels\Schemas;

use App\Models\M3uSource;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ChannelForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informations éditoriales')
                    ->columns(2)
                    ->schema([
                        TextInput::make('display_name')
                            ->label('Nom affiché aux clients')
                            ->required()
                            ->maxLength(191),
                        Select::make('category_id')
                            ->label('Catégorie')
                            ->relationship('category', 'name')
                            ->searchable()
                            ->preload(),
                        TextInput::make('custom_logo')
                            ->label('Logo personnalisé (URL)')
                            ->url()
                            ->maxLength(1000)
                            ->placeholder('Laisser vide pour utiliser le logo M3U'),
                        TextInput::make('sort_order')
                            ->label("Ordre d'affichage")
                            ->numeric()
                            ->default(0)
                            ->required(),
                        Toggle::make('is_active')
                            ->label('Chaîne active (visible clients)')
                            ->default(true),
                        Toggle::make('manual_override')
                            ->label('Protéger contre les syncs M3U')
                            ->helperText('Préserve le nom, la catégorie, le logo et le statut actif lors des prochaines synchronisations.')
                            ->default(true),
                        Toggle::make('is_adult')
                            ->label('Contrôle parental (PIN requis)')
                            ->default(false),
                    ]),
                Section::make('Métadonnées techniques & Flux')
                    ->columns(2)
                    ->collapsed()
                    ->schema([
                        Select::make('m3u_source_id')
                            ->label('Source M3U')
                            ->relationship('source', 'name')
                            ->default(fn () => M3uSource::first()?->id)
                            ->required(),
                        TextInput::make('tvg_id')
                            ->label('TVG-ID (EPG)')
                            ->maxLength(191),
                        TextInput::make('country')
                            ->label('Pays (ISO)')
                            ->maxLength(10),
                        TextInput::make('quality')
                            ->label('Qualité')
                            ->maxLength(20),
                        TextInput::make('stream_url')
                            ->label('URL du flux')
                            ->url()
                            ->required()
                            ->maxLength(1500)
                            ->columnSpanFull(),
                        TextInput::make('http_user_agent')
                            ->label('HTTP User-Agent')
                            ->maxLength(500),
                        TextInput::make('http_referrer')
                            ->label('HTTP Referer')
                            ->maxLength(1000),
                    ]),
            ]);
    }
}
