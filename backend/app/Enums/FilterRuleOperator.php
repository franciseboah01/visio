<?php

namespace App\Enums;

enum FilterRuleOperator: string
{
    case Equals = 'equals';
    case Contains = 'contains';
    case StartsWith = 'starts_with';
    case Regex = 'regex';

    public function label(): string
    {
        return match ($this) {
            self::Equals => 'Est égal à',
            self::Contains => 'Contient',
            self::StartsWith => 'Commence par',
            self::Regex => 'Expression régulière (Regex)',
        };
    }
}
