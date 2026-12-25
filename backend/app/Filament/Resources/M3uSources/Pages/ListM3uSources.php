<?php

namespace App\Filament\Resources\M3uSources\Pages;

use App\Filament\Resources\M3uSources\M3uSourceResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListM3uSources extends ListRecords
{
    protected static string $resource = M3uSourceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
