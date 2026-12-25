<?php

namespace App\Filament\Resources\UserDevices;

use App\Filament\Resources\UserDevices\Pages\ListUserDevices;
use App\Filament\Resources\UserDevices\Tables\UserDevicesTable;
use App\Models\UserDevice;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class UserDeviceResource extends Resource
{
    protected static ?string $model = UserDevice::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDevicePhoneMobile;

    protected static string|UnitEnum|null $navigationGroup = 'Clients & Abonnements';

    protected static ?string $navigationLabel = 'Appareils connectés';

    protected static ?string $modelLabel = 'Appareil';

    protected static ?string $pluralModelLabel = 'Appareils';

    protected static ?int $navigationSort = 30;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return UserDevicesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUserDevices::route('/'),
        ];
    }
}
