<?php

namespace App\Filament\Resources\M3uFilterRules\Pages;

use App\Filament\Resources\M3uFilterRules\M3uFilterRuleResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditM3uFilterRule extends EditRecord
{
    protected static string $resource = M3uFilterRuleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
