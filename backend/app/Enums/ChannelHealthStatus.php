<?php

namespace App\Enums;

enum ChannelHealthStatus: string
{
    case Unknown = 'unknown';
    case Online = 'online';
    case Offline = 'offline';

    public function label(): string
    {
        return match ($this) {
            self::Unknown => 'Inconnu',
            self::Online => 'En ligne',
            self::Offline => 'Hors ligne',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Unknown => 'gray',
            self::Online => 'success',
            self::Offline => 'danger',
        };
    }
}
