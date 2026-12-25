<?php

namespace App\Jobs;

use App\Models\M3uSource;
use App\Services\M3u\M3uSyncService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncM3uJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 300;

    public int $tries = 2;

    public function __construct(public readonly int $m3uSourceId) {}

    public function handle(M3uSyncService $syncService): void
    {
        $source = M3uSource::find($this->m3uSourceId);
        if (! $source) {
            return;
        }

        $syncService->sync($source);
    }
}
