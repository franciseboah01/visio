<?php

namespace App\Jobs;

use App\Models\M3uSource;
use App\Services\Epg\EpgSyncService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncEpgJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 300;

    public int $tries = 2;

    public function __construct(public readonly int $m3uSourceId) {}

    public function handle(EpgSyncService $epgSyncService): void
    {
        $source = M3uSource::find($this->m3uSourceId);
        if (! $source || blank($source->epg_url)) {
            return;
        }

        $epgSyncService->sync($source);
    }
}
