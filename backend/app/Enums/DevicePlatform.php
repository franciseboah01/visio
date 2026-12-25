<?php

namespace App\Enums;

enum DevicePlatform: string
{
    case AndroidMobile = 'android_mobile';
    case AndroidTv = 'android_tv';
    case Windows = 'windows';
    case Ios = 'ios';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::AndroidMobile => 'Android Mobile',
            self::AndroidTv => 'Android TV',
            self::Windows => 'Windows PC',
            self::Ios => 'iOS',
            self::Other => 'Autre',
        };
    }
}
