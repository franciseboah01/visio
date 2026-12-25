<?php

namespace App\Services\M3u;

use App\Enums\SyncStatus;
use App\Models\AppSetting;
use App\Models\Category;
use App\Models\Channel;
use App\Models\M3uSource;
use App\Models\M3uSyncLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class M3uSyncService
{
    public function __construct(
        private readonly M3uParserService $parser,
        private readonly M3uFilterEngine $filterEngine,
    ) {}

    /**
     * Télécharge (ou lit un contenu fourni) et synchronise une source M3U.
     */
    public function sync(M3uSource $source, ?string $rawM3uContent = null): M3uSyncLog
    {
        // Évite le timeout PHP 30s lors d'un import synchrone depuis Filament
        @set_time_limit(300);

        if (DB::connection()->getDriverName() === 'sqlite' && DB::transactionLevel() === 0) {
            DB::statement('PRAGMA temp_store = MEMORY');
        }

        $startedAt = now();
        $startMicro = microtime(true);

        $log = $source->syncLogs()->create([
            'status' => SyncStatus::Running,
            'started_at' => $startedAt,
        ]);

        $source->update([
            'last_sync_status' => SyncStatus::Running,
            'last_sync_message' => 'Synchronisation en cours...',
        ]);

        $tempFile = null;

        try {
            $activeRules = $source->filterRules()->where('is_active', true)->orderBy('priority')->get();

            if ($rawM3uContent !== null) {
                $entries = $this->parser->parseString($rawM3uContent);
            } else {
                $tempFile = $this->downloadToTempFile($source->url);
                $entries = $this->parser->parseFile($tempFile);
            }

            /** @var array<string, int> $categoryCache */
            $categoryCache = Category::query()
                ->whereNotNull('source_group_name')
                ->pluck('id', 'source_group_name')
                ->all();

            /** @var \Illuminate\Support\Collection<string, Channel> $existingByHash */
            $existingByHash = Channel::query()
                ->select(['id', 'external_hash', 'tvg_id', 'manual_override'])
                ->get()
                ->keyBy('external_hash');

            $totalParsed = 0;
            $totalMatched = 0;
            $totalCreated = 0;
            $totalUpdated = 0;
            $syncTimestamp = now();
            $syncTimestampStr = $syncTimestamp->toDateTimeString();

            /** @var list<array<string, mixed>> $insertBatch */
            $insertBatch = [];
            /** @var array<string, bool> $seenHashesInRun */
            $seenHashesInRun = [];

            DB::transaction(function () use (
                $entries,
                $source,
                $activeRules,
                &$categoryCache,
                &$existingByHash,
                &$totalParsed,
                &$totalMatched,
                &$totalCreated,
                &$totalUpdated,
                $syncTimestamp,
                $syncTimestampStr,
                &$insertBatch,
                &$seenHashesInRun
            ): void {
                foreach ($entries as $entry) {
                    $totalParsed++;

                    if (! $this->filterEngine->matches($entry, $source, $activeRules)) {
                        continue;
                    }

                    $totalMatched++;

                    $hash = $entry->externalHash();
                    if (isset($seenHashesInRun[$hash])) {
                        continue;
                    }
                    $seenHashesInRun[$hash] = true;

                    $groupName = $entry->primaryGroup();
                    $categoryId = $this->resolveCategoryId($groupName, $categoryCache);

                    /** @var Channel|null $existing */
                    $existing = $existingByHash->get($hash);

                    if (! $existing) {
                        $insertBatch[] = [
                            'm3u_source_id' => $source->id,
                            'category_id' => $categoryId,
                            'external_hash' => $hash,
                            'tvg_id' => $entry->tvgId,
                            'source_name' => $entry->sourceName,
                            'display_name' => $entry->displayName,
                            'quality' => $entry->quality,
                            'is_geo_blocked' => $entry->isGeoBlocked,
                            'is_not_247' => $entry->isNot247,
                            'source_logo' => $entry->logo,
                            'country' => $entry->country,
                            'language' => $entry->language,
                            'stream_url' => $entry->streamUrl,
                            'http_user_agent' => $entry->httpUserAgent,
                            'http_referrer' => $entry->httpReferrer,
                            'is_active' => true,
                            'manual_override' => false,
                            'is_adult' => false,
                            'sort_order' => 0,
                            'health_status' => 'unknown',
                            'last_seen_in_m3u_at' => $syncTimestampStr,
                            'created_at' => $syncTimestampStr,
                            'updated_at' => $syncTimestampStr,
                        ];
                        $totalCreated++;

                        if (count($insertBatch) >= 40) {
                            Channel::insert($insertBatch);
                            $insertBatch = [];
                        }
                    } elseif ($existing->manual_override) {
                        // Préserve le travail éditorial de l'admin (display_name, category_id, custom_logo, is_active)
                        Channel::whereKey($existing->id)->update([
                            'tvg_id' => $entry->tvgId ?? $existing->tvg_id,
                            'source_name' => $entry->sourceName,
                            'quality' => $entry->quality,
                            'is_geo_blocked' => $entry->isGeoBlocked,
                            'is_not_247' => $entry->isNot247,
                            'source_logo' => $entry->logo,
                            'stream_url' => $entry->streamUrl,
                            'http_user_agent' => $entry->httpUserAgent,
                            'http_referrer' => $entry->httpReferrer,
                            'last_seen_in_m3u_at' => $syncTimestamp,
                        ]);
                        $totalUpdated++;
                    } else {
                        Channel::whereKey($existing->id)->update([
                            'category_id' => $categoryId,
                            'tvg_id' => $entry->tvgId,
                            'source_name' => $entry->sourceName,
                            'display_name' => $entry->displayName,
                            'quality' => $entry->quality,
                            'is_geo_blocked' => $entry->isGeoBlocked,
                            'is_not_247' => $entry->isNot247,
                            'source_logo' => $entry->logo,
                            'country' => $entry->country,
                            'language' => $entry->language,
                            'stream_url' => $entry->streamUrl,
                            'http_user_agent' => $entry->httpUserAgent,
                            'http_referrer' => $entry->httpReferrer,
                            'last_seen_in_m3u_at' => $syncTimestamp,
                        ]);
                        $totalUpdated++;
                    }
                }

                if ($insertBatch !== []) {
                    Channel::insert($insertBatch);
                }
            });

            $durationMs = (int) round((microtime(true) - $startMicro) * 1000);
            $summary = "{$totalMatched} retenue(s) sur {$totalParsed} lue(s) ({$totalCreated} ajoutée(s), {$totalUpdated} mise(s) à jour).";

            $log->update([
                'status' => SyncStatus::Success,
                'total_parsed' => $totalParsed,
                'total_matched' => $totalMatched,
                'total_created' => $totalCreated,
                'total_updated' => $totalUpdated,
                'duration_ms' => $durationMs,
                'message' => $summary,
                'finished_at' => now(),
            ]);

            $source->update([
                'last_synced_at' => now(),
                'last_sync_status' => SyncStatus::Success,
                'last_sync_message' => $summary,
            ]);

            AppSetting::incrementCatalogVersion();

            return $log->refresh();
        } catch (Throwable $e) {
            $durationMs = (int) round((microtime(true) - $startMicro) * 1000);

            $log->update([
                'status' => SyncStatus::Failed,
                'duration_ms' => $durationMs,
                'message' => $e->getMessage(),
                'finished_at' => now(),
            ]);

            $source->update([
                'last_sync_status' => SyncStatus::Failed,
                'last_sync_message' => $e->getMessage(),
            ]);

            throw $e;
        } finally {
            if ($tempFile !== null && is_file($tempFile)) {
                @unlink($tempFile);
            }
        }
    }

    private function downloadToTempFile(string $url): string
    {
        $tmpDir = storage_path('app/private/tmp');
        File::ensureDirectoryExists($tmpDir);

        $tempPath = $tmpDir.DIRECTORY_SEPARATOR.'visio_m3u_'.Str::uuid()->toString().'.m3u';

        $response = Http::timeout(120)
            ->connectTimeout(15)
            ->withOptions(['sink' => $tempPath])
            ->get($url);

        if (! $response->successful()) {
            @unlink($tempPath);
            throw new \RuntimeException("Échec du téléchargement M3U (HTTP {$response->status()}).");
        }

        return $tempPath;
    }

    /**
     * @param  array<string, int>  $categoryCache
     */
    private function resolveCategoryId(string $groupName, array &$categoryCache): int
    {
        $key = mb_substr(trim($groupName) !== '' ? trim($groupName) : 'Undefined', 0, 191);

        if (isset($categoryCache[$key])) {
            return $categoryCache[$key];
        }

        $baseSlug = Str::slug($key) ?: 'categorie';
        $slug = $baseSlug;
        $counter = 2;

        while (Category::where('slug', $slug)->exists()) {
            $slug = "{$baseSlug}-{$counter}";
            $counter++;
        }

        $category = Category::create([
            'source_group_name' => $key,
            'name' => mb_substr($key, 0, 120),
            'slug' => mb_substr($slug, 0, 140),
            'is_visible' => true,
            'is_adult' => false,
        ]);

        $categoryCache[$key] = $category->id;

        return $category->id;
    }
}
