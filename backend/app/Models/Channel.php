<?php

namespace App\Models;

use App\Enums\ChannelHealthStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Channel extends Model
{
    protected $fillable = [
        'm3u_source_id',
        'category_id',
        'external_hash',
        'tvg_id',
        'source_name',
        'display_name',
        'quality',
        'is_geo_blocked',
        'is_not_247',
        'source_logo',
        'custom_logo',
        'country',
        'language',
        'stream_url',
        'http_user_agent',
        'http_referrer',
        'is_active',
        'manual_override',
        'is_adult',
        'sort_order',
        'health_status',
        'last_checked_at',
        'last_seen_in_m3u_at',
    ];

    protected function casts(): array
    {
        return [
            'is_geo_blocked' => 'boolean',
            'is_not_247' => 'boolean',
            'is_active' => 'boolean',
            'manual_override' => 'boolean',
            'is_adult' => 'boolean',
            'sort_order' => 'integer',
            'health_status' => ChannelHealthStatus::class,
            'last_checked_at' => 'datetime',
            'last_seen_in_m3u_at' => 'datetime',
        ];
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(M3uSource::class, 'm3u_source_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function epgPrograms(): HasMany
    {
        return $this->hasMany(EpgProgram::class, 'tvg_id', 'tvg_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function effectiveLogo(): ?string
    {
        return $this->custom_logo ?: $this->source_logo;
    }

    /**
     * En-têtes HTTP à transmettre au lecteur vidéo (media_kit).
     *
     * @return array<string, string>
     */
    public function httpHeaders(): array
    {
        $headers = [];

        if (filled($this->http_user_agent)) {
            $headers['User-Agent'] = $this->http_user_agent;
        }

        if (filled($this->http_referrer)) {
            $headers['Referer'] = $this->http_referrer;
        }

        return $headers;
    }
}
