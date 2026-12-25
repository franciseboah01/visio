<?php

namespace App\Console\Commands;

use App\Services\SubscriptionService;
use Illuminate\Console\Command;

class SyncSubscriptionsCommand extends Command
{
    protected $signature = 'visio:sync-subscriptions';

    protected $description = 'Met à jour les statuts des abonnements (essai, prolongation, expiration).';

    public function handle(SubscriptionService $service): int
    {
        $stats = $service->syncStatuses();

        $this->info(sprintf(
            'Synchronisation terminée : %d essai(s) expiré(s), %d passé(s) en prolongation, %d actif(s) expiré(s), %d prolongation(s) expirée(s).',
            $stats['trials_expired'],
            $stats['moved_to_grace'],
            $stats['actives_expired'],
            $stats['grace_expired'],
        ));

        return self::SUCCESS;
    }
}
