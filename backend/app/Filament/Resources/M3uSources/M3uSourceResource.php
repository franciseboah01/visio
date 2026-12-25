<?php

namespace App\Filament\Resources\M3uSources;

use App\Filament\Resources\M3uSources\Pages\CreateM3uSource;
use App\Filament\Resources\M3uSources\Pages\EditM3uSource;
use App\Filament\Resources\M3uSources\Pages\ListM3uSources;
use App\Filament\Resources\M3uSources\Schemas\M3uSourceForm;
use App\Filament\Resources\M3uSources\Tables\M3uSourcesTable;
use App\Models\M3uSource;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class M3uSourceResource extends Resource
{
    protected static ?string $model = M3uSource::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRss;

    protected static string|UnitEnum|null $navigationGroup = 'Catalogue TV';

    protected static ?string $navigationLabel = 'Source M3U & EPG';

    protected static ?string $modelLabel = 'Source M3U';

    protected static ?string $pluralModelLabel = 'Sources M3U';

    protected static ?int $navigationSort = 10;

    public static function form(Schema $schema): Schema
    {
        return M3uSourceForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return M3uSourcesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListM3uSources::route('/'),
            'create' => CreateM3uSource::route('/create'),
            'edit' => EditM3uSource::route('/{record}/edit'),
        ];
    }
}
