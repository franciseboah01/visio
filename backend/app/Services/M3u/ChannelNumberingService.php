<?php

namespace App\Services\M3u;

use App\Models\AppSetting;
use App\Models\Channel;
use Illuminate\Support\Facades\DB;

class ChannelNumberingService
{
    /**
     * Numérote TOUTES les chaînes (actives et inactives) à partir de $startNumber (par défaut 2) :
     * 1. Pays prioritaires dans l'ordre donné (par défaut CI puis FR)
     * 2. Tous les autres pays à la suite.
     *
     * @param  list<string>  $priorityCountries
     */
    public function renumberAllChannels(array $priorityCountries = ['CI', 'FR'], int $startNumber = 2): int
    {
        $priorityUpper = array_values(array_unique(array_map('strtoupper', $priorityCountries)));

        $channels = Channel::query()
            ->select(['id', 'country', 'display_name'])
            ->orderBy('display_name')
            ->get();

        $ordered = $channels->sort(function (Channel $a, Channel $b) use ($priorityUpper): int {
            $posA = array_search(strtoupper((string) $a->country), $priorityUpper, true);
            $posB = array_search(strtoupper((string) $b->country), $priorityUpper, true);

            $rankA = $posA === false ? 999 : $posA;
            $rankB = $posB === false ? 999 : $posB;

            if ($rankA !== $rankB) {
                return $rankA <=> $rankB;
            }

            $countryCmp = strcmp((string) $a->country, (string) $b->country);
            if ($countryCmp !== 0) {
                return $countryCmp;
            }

            return strcasecmp($a->display_name, $b->display_name);
        })->values();

        @set_time_limit(300);

        DB::transaction(function () use ($ordered, $startNumber): void {
            $pdo = DB::connection()->getPdo();
            $stmt = $pdo->prepare('UPDATE channels SET sort_order = ? WHERE id = ?');

            $number = $startNumber;
            foreach ($ordered as $channel) {
                $stmt->execute([$number, $channel->id]);
                $number++;
            }
        });

        AppSetting::incrementCatalogVersion();

        return $ordered->count();
    }
}
