<?php

namespace App\Models;

use App\Enums\SyncStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class M3uSource extends Model
{
    protected $fillable = [
        'name',
        'url',
        'epg_url',
        'exclude_geo_blocked',
        'exclude_not_247',
        'sync_interval_hours',
        'is_active',
        'last_synced_at',
        'last_sync_status',
        'last_sync_message',
    ];

    protected function casts(): array
    {
        return [
            'exclude_geo_blocked' => 'boolean',
            'exclude_not_247' => 'boolean',
            'sync_interval_hours' => 'integer',
            'is_active' => 'boolean',
            'last_synced_at' => 'datetime',
            'last_sync_status' => SyncStatus::class,
        ];
    }

    public function filterRules(): HasMany
    {
        return $this->hasMany(M3uFilterRule::class)->orderBy('priority');
    }

    public function syncLogs(): HasMany
    {
        return $this->hasMany(M3uSyncLog::class)->latest('id');
    }

    public function channels(): HasMany
    {
        return $this->hasMany(Channel::class);
    }
}
