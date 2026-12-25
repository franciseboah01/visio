<?php

namespace App\Enums;

enum FilterRuleField: string
{
    case GroupTitle = 'group_title';
    case Country = 'country';
    case Language = 'language';
    case ChannelName = 'channel_name';
    case TvgId = 'tvg_id';
    case Quality = 'quality';
    case Url = 'url';

    public function label(): string
    {
        return match ($this) {
            self::GroupTitle => 'Catégorie (group-title)',
            self::Country => 'Pays (code ISO)',
            self::Language => 'Langue',
            self::ChannelName => 'Nom de la chaîne',
            self::TvgId => 'TVG-ID',
            self::Quality => 'Qualité (720p, 1080p...)',
            self::Url => 'URL du flux',
        };
    }
}
