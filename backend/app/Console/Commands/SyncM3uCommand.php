<?php

namespace App\Console\Commands;

use App\Models\M3uSource;
use App\Services\M3u\M3uSyncService;
use Illuminate\Console\Command;

class SyncM3uCommand extends Command
{
    protected $signature = 'visio:sync-m3u {--source= : ID de la source M3U spécifique}';

    protected $description = 'Télécharge, parse et filtre la source M3U active.';

    public function handle(M3uSyncService $syncService): int
    {
        $query = M3uSource::where('is_active', true);

        if ($this->option('source')) {
            $query->whereKey((int) $this->option('source'));
        }

        $sources = $query->get();

        if ($sources->isEmpty()) {
            $this->warn('Aucune source M3U active trouvée.');

            return self::SUCCESS;
        }

        foreach ($sources as $source) {
            $this->info("Synchronisation de « {$source->name} » ({$source->url})...");
            $log = $syncService->sync($source);
            $this->info($log->message);
        }

        return self::SUCCESS;
    }
}
