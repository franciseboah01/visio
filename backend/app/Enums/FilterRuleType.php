<?php

namespace App\Enums;

enum FilterRuleType: string
{
    case Include = 'include';
    case Exclude = 'exclude';

    public function label(): string
    {
        return match ($this) {
            self::Include => 'Inclure (Whitelist)',
            self::Exclude => 'Exclure (Blacklist)',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Include => 'success',
            self::Exclude => 'danger',
        };
    }
}
