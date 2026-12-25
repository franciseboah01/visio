<?php

namespace App\Filament\Resources\M3uFilterRules;

use App\Filament\Resources\M3uFilterRules\Pages\CreateM3uFilterRule;
use App\Filament\Resources\M3uFilterRules\Pages\EditM3uFilterRule;
use App\Filament\Resources\M3uFilterRules\Pages\ListM3uFilterRules;
use App\Filament\Resources\M3uFilterRules\Schemas\M3uFilterRuleForm;
use App\Filament\Resources\M3uFilterRules\Tables\M3uFilterRulesTable;
use App\Models\M3uFilterRule;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class M3uFilterRuleResource extends Resource
{
    protected static ?string $model = M3uFilterRule::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFunnel;

    protected static string|UnitEnum|null $navigationGroup = 'Catalogue TV';

    protected static ?string $navigationLabel = 'Règles de filtrage';

    protected static ?string $modelLabel = 'Règle de filtrage';

    protected static ?string $pluralModelLabel = 'Règles de filtrage';

    protected static ?int $navigationSort = 20;

    public static function form(Schema $schema): Schema
    {
        return M3uFilterRuleForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return M3uFilterRulesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListM3uFilterRules::route('/'),
            'create' => CreateM3uFilterRule::route('/create'),
            'edit' => EditM3uFilterRule::route('/{record}/edit'),
        ];
    }
}
