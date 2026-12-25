<?php

namespace App\Filament\Resources\M3uFilterRules\Schemas;

use App\Enums\FilterRuleField;
use App\Enums\FilterRuleOperator;
use App\Enums\FilterRuleType;
use App\Models\M3uSource;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class M3uFilterRuleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Règle de filtrage automatique')
                    ->description("Si au moins une règle « Inclure » est active, seules les chaînes correspondantes sont importées. Les règles « Exclure » s'appliquent toujours en priorité finale.")
                    ->columns(2)
                    ->schema([
                        Select::make('m3u_source_id')
                            ->label('Source M3U')
                            ->relationship('source', 'name')
                            ->default(fn () => M3uSource::first()?->id)
                            ->required(),
                        Select::make('rule_type')
                            ->label('Type de règle')
                            ->options(collect(FilterRuleType::cases())->mapWithKeys(fn (FilterRuleType $t) => [$t->value => $t->label()]))
                            ->default(FilterRuleType::Include->value)
                            ->required(),
                        Select::make('field')
                            ->label('Champ ciblé')
                            ->options(collect(FilterRuleField::cases())->mapWithKeys(fn (FilterRuleField $f) => [$f->value => $f->label()]))
                            ->default(FilterRuleField::Country->value)
                            ->required(),
                        Select::make('operator')
                            ->label('Opérateur')
                            ->options(collect(FilterRuleOperator::cases())->mapWithKeys(fn (FilterRuleOperator $o) => [$o->value => $o->label()]))
                            ->default(FilterRuleOperator::Equals->value)
                            ->required(),
                        TextInput::make('value')
                            ->label('Valeur')
                            ->helperText('Exemples : CI, FR, SN pour Pays · Sports, News, Movies pour Catégorie · 1080p pour Qualité.')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('priority')
                            ->label('Priorité')
                            ->numeric()
                            ->default(0)
                            ->required(),
                        Toggle::make('is_active')
                            ->label('Règle active')
                            ->default(true),
                    ]),
            ]);
    }
}
