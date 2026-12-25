<?php

namespace App\Services\Epg;

use App\Models\Channel;
use App\Models\EpgProgram;
use App\Models\M3uSource;
use Carbon\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use XMLReader;

class EpgSyncService
{
    /**
     * Synchronise les programmes XMLTV uniquement pour les chaînes actives dans la fenêtre [-2h, +48h].
     *
     * @return array{imported: int, purged: int}
     */
    public function sync(M3uSource $source, ?string $rawXmlContent = null): array
    {
        @set_time_limit(300);

        $activeTvgIds = Channel::active()
            ->whereNotNull('tvg_id')
            ->distinct()
            ->pluck('tvg_id')
            ->flip()
            ->all();

        // Purge des programmes passés de plus de 24h
        $purged = EpgProgram::where('ends_at', '<', now()->subHours(24))->delete();

        if ($activeTvgIds === []) {
            return ['imported' => 0, 'purged' => $purged];
        }

        $tempFile = null;

        try {
            $tmpDir = storage_path('app/private/tmp');
            File::ensureDirectoryExists($tmpDir);

            if ($rawXmlContent !== null) {
                $tempFile = $tmpDir.DIRECTORY_SEPARATOR.'visio_epg_'.Str::uuid()->toString().'.xml';
                file_put_contents($tempFile, $rawXmlContent);
            } else {
                if (blank($source->epg_url)) {
                    return ['imported' => 0, 'purged' => $purged];
                }
                $tempFile = $this->downloadXmltv($source->epg_url, $tmpDir);
            }

            $windowStart = now()->subHours(2);
            $windowEnd = now()->addHours(48);

            $reader = new XMLReader();
            if (! $reader->open($tempFile)) {
                throw new \RuntimeException("Impossible d'ouvrir le fichier XMLTV.");
            }

            $batch = [];
            $imported = 0;

            // Supprimer les programmes futurs des chaînes actives pour éviter les doublons
            EpgProgram::whereIn('tvg_id', array_keys($activeTvgIds))
                ->where('ends_at', '>=', $windowStart)
                ->delete();

            while ($reader->read()) {
                if ($reader->nodeType !== XMLReader::ELEMENT || $reader->name !== 'programme') {
                    continue;
                }

                $channelTvgId = (string) $reader->getAttribute('channel');
                if ($channelTvgId === '' || ! isset($activeTvgIds[$channelTvgId])) {
                    continue;
                }

                $startsAt = $this->parseXmltvDate($reader->getAttribute('start'));
                $endsAt = $this->parseXmltvDate($reader->getAttribute('stop'));

                if (! $startsAt || ! $endsAt || $endsAt->lt($windowStart) || $startsAt->gt($windowEnd)) {
                    continue;
                }

                $xmlNode = @simplexml_load_string($reader->readOuterXml());
                if ($xmlNode === false) {
                    continue;
                }

                $title = trim((string) ($xmlNode->title[0] ?? ''));
                if ($title === '') {
                    continue;
                }

                $description = trim((string) ($xmlNode->desc[0] ?? ''));

                $batch[] = [
                    'tvg_id' => mb_substr($channelTvgId, 0, 191),
                    'title' => mb_substr($title, 0, 255),
                    'description' => $description !== '' ? $description : null,
                    'starts_at' => $startsAt->toDateTimeString(),
                    'ends_at' => $endsAt->toDateTimeString(),
                ];

                if (count($batch) >= 500) {
                    EpgProgram::insert($batch);
                    $imported += count($batch);
                    $batch = [];
                }
            }

            if ($batch !== []) {
                EpgProgram::insert($batch);
                $imported += count($batch);
            }

            $reader->close();

            return ['imported' => $imported, 'purged' => $purged];
        } finally {
            if ($tempFile !== null && is_file($tempFile)) {
                @unlink($tempFile);
            }
        }
    }

    private function downloadXmltv(string $url, string $tmpDir): string
    {
        $downloadPath = $tmpDir.DIRECTORY_SEPARATOR.'visio_epg_dl_'.Str::uuid()->toString().'.tmp';

        $response = Http::timeout(120)
            ->connectTimeout(15)
            ->withOptions(['sink' => $downloadPath])
            ->get($url);

        if (! $response->successful()) {
            @unlink($downloadPath);
            throw new \RuntimeException("Échec du téléchargement EPG (HTTP {$response->status()}).");
        }

        // Décompression transparente si fichier gzip (.xml.gz)
        $magic = file_get_contents($downloadPath, false, null, 0, 2);
        if ($magic === "\x1f\x8b") {
            $xmlPath = $tmpDir.DIRECTORY_SEPARATOR.'visio_epg_xml_'.Str::uuid()->toString().'.xml';

            $gz = gzopen($downloadPath, 'rb');
            $out = fopen($xmlPath, 'wb');
            if ($gz && $out) {
                while (! gzeof($gz)) {
                    fwrite($out, (string) gzread($gz, 65536));
                }
                gzclose($gz);
                fclose($out);
            }
            @unlink($downloadPath);

            return $xmlPath;
        }

        return $downloadPath;
    }

    private function parseXmltvDate(?string $raw): ?Carbon
    {
        if (blank($raw)) {
            return null;
        }

        // Format XMLTV standard : "20261225140000 +0000" ou "20261225140000"
        $trimmed = trim($raw);
        if (preg_match('/^(\d{14})(?:\s*([+-]\d{4}))?/', $trimmed, $m)) {
            $tz = $m[2] ?? '+0000';

            return Carbon::createFromFormat('YmdHis O', "{$m[1]} {$tz}")?->setTimezone(config('app.timezone'));
        }

        return null;
    }
}
