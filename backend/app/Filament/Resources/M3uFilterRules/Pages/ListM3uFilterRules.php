<?php

namespace App\Filament\Resources\M3uFilterRules\Pages;

use App\Filament\Resources\M3uFilterRules\M3uFilterRuleResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListM3uFilterRules extends ListRecords
{
    protected static string $resource = M3uFilterRuleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
