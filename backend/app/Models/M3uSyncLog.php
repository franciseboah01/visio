<?php

namespace App\Models;

use App\Enums\SyncStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class M3uSyncLog extends Model
{
    protected $fillable = [
        'm3u_source_id',
        'status',
        'total_parsed',
        'total_matched',
        'total_created',
        'total_updated',
        'duration_ms',
        'message',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => SyncStatus::class,
            'total_parsed' => 'integer',
            'total_matched' => 'integer',
            'total_created' => 'integer',
            'total_updated' => 'integer',
            'duration_ms' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(M3uSource::class, 'm3u_source_id');
    }
}
