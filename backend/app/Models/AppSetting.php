<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class AppSetting extends Model
{
    public const CACHE_PREFIX = 'visio_setting:';

    protected $fillable = [
        'key',
        'value',
        'type',
        'description',
    ];

    public static function getValue(string $key, mixed $default = null): mixed
    {
        return Cache::remember(self::CACHE_PREFIX.$key, now()->addMinutes(30), function () use ($key, $default) {
            $setting = static::where('key', $key)->first();

            if (! $setting) {
                return $default;
            }

            return match ($setting->type) {
                'integer' => (int) $setting->value,
                'boolean' => filter_var($setting->value, FILTER_VALIDATE_BOOLEAN),
                'json' => json_decode((string) $setting->value, true),
                default => $setting->value,
            };
        });
    }

    public static function setValue(string $key, mixed $value, string $type = 'string', ?string $description = null): self
    {
        $stored = match ($type) {
            'boolean' => $value ? '1' : '0',
            'json' => json_encode($value),
            default => (string) $value,
        };

        $payload = [
            'value' => $stored,
            'type' => $type,
        ];

        if ($description !== null) {
            $payload['description'] = $description;
        }

        $setting = static::updateOrCreate(['key' => $key], $payload);

        Cache::forget(self::CACHE_PREFIX.$key);

        return $setting;
    }

    public static function trialDays(): int
    {
        return max(0, (int) static::getValue('trial_days', 3));
    }

    public static function graceDays(): int
    {
        return max(0, (int) static::getValue('grace_days', 2));
    }

    public static function maxDevicesPerUser(): int
    {
        return max(1, (int) static::getValue('max_devices_per_user', 2));
    }

    public static function incrementCatalogVersion(): int
    {
        $next = ((int) static::getValue('catalog_version', 1)) + 1;
        static::setValue('catalog_version', $next, 'integer');

        return $next;
    }
}
