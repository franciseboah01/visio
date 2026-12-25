<?php

namespace App\Enums;

enum PlanCode: string
{
    case Monthly = 'monthly';
    case Quarterly = 'quarterly';
    case Semiannual = 'semiannual';
    case Annual = 'annual';

    public function label(): string
    {
        return match ($this) {
            self::Monthly => 'Mensuel',
            self::Quarterly => 'Trimestriel',
            self::Semiannual => 'Semestriel',
            self::Annual => 'Annuel',
        };
    }
}
