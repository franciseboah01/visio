<?php

namespace App\Filament\Resources\Channels\Pages;

use App\Filament\Resources\Channels\ChannelResource;
use App\Models\AppSetting;
use Filament\Resources\Pages\CreateRecord;

class CreateChannel extends CreateRecord
{
    protected static string $resource = ChannelResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['source_name'] = $data['display_name'];
        $data['external_hash'] = hash('sha256', (string) $data['stream_url']);
        $data['manual_override'] = true;

        return $data;
    }

    protected function afterCreate(): void
    {
        AppSetting::incrementCatalogVersion();
    }
}
