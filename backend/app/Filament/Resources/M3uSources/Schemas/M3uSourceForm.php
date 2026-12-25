<?php

namespace App\Filament\Resources\M3uSources\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class M3uSourceForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Source M3U GitHub & EPG')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('Nom de la source')
                            ->required()
                            ->maxLength(120),
                        TextInput::make('sync_interval_hours')
                            ->label('Intervalle de sync auto (heures)')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(168)
                            ->default(12)
                            ->required(),
                        TextInput::make('url')
                            ->label('URL du fichier M3U (GitHub)')
                            ->url()
                            ->required()
                            ->maxLength(1000)
                            ->columnSpanFull()
                            ->placeholder('https://iptv-org.github.io/iptv/index.m3u'),
                        TextInput::make('epg_url')
                            ->label('URL Guide TV EPG (XMLTV .xml ou .xml.gz — optionnel)')
                            ->url()
                            ->maxLength(1000)
                            ->columnSpanFull(),
                    ]),
                Section::make('Filtres rapides iptv-org')
                    ->columns(3)
                    ->schema([
                        Toggle::make('exclude_geo_blocked')
                            ->label('Exclure [Geo-blocked]')
                            ->helperText('Ignore les flux marqués géo-bloqués.')
                            ->default(true),
                        Toggle::make('exclude_not_247')
                            ->label('Exclure [Not 24/7]')
                            ->helperText('Ignore les flux non disponibles 24h/24.')
                            ->default(false),
                        Toggle::make('is_active')
                            ->label('Source active')
                            ->default(true),
                    ]),
            ]);
    }
}
