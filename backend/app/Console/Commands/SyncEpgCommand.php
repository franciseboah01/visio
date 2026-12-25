<?php

namespace App\Console\Commands;

use App\Models\M3uSource;
use App\Services\Epg\EpgSyncService;
use Illuminate\Console\Command;

class SyncEpgCommand extends Command
{
    protected $signature = 'visio:sync-epg';

    protected $description = 'Synchronise le guide TV (EPG XMLTV) pour les chaînes actives.';

    public function handle(EpgSyncService $epgSyncService): int
    {
        $sources = M3uSource::where('is_active', true)->whereNotNull('epg_url')->get();

        foreach ($sources as $source) {
            $result = $epgSyncService->sync($source);
            $this->info("EPG « {$source->name} » : {$result['imported']} programme(s) importé(s), {$result['purged']} purgé(s).");
        }

        return self::SUCCESS;
    }
}
