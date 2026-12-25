<?php

namespace App\Models;

use App\Enums\DevicePlatform;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laravel\Sanctum\PersonalAccessToken;

class UserDevice extends Model
{
    protected $fillable = [
        'user_id',
        'token_id',
        'device_id',
        'device_name',
        'platform',
        'app_version',
        'ip_address',
        'last_seen_at',
        'revoked_at',
    ];

    protected function casts(): array
    {
        return [
            'platform' => DevicePlatform::class,
            'last_seen_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('revoked_at');
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null;
    }

    public function revoke(): void
    {
        if ($this->token_id) {
            PersonalAccessToken::whereKey($this->token_id)->delete();
        }

        $this->forceFill([
            'token_id' => null,
            'revoked_at' => now(),
        ])->save();
    }
}
