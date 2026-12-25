<?php

namespace App\Filament\Resources\M3uSources\Pages;

use App\Filament\Resources\M3uSources\M3uSourceResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditM3uSource extends EditRecord
{
    protected static string $resource = M3uSourceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
