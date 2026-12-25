<?php

namespace App\Services\M3u;

use Generator;

class M3uParserService
{
    /**
     * Parse un fichier M3U en streaming ligne par ligne (faible empreinte mémoire).
     *
     * @return Generator<int, ParsedM3uEntry>
     */
    public function parseFile(string $filePath): Generator
    {
        $handle = fopen($filePath, 'rb');
        if ($handle === false) {
            throw new \RuntimeException("Impossible d'ouvrir le fichier M3U : {$filePath}");
        }

        try {
            yield from $this->parseLines(function () use ($handle): ?string {
                $line = fgets($handle);

                return $line === false ? null : $line;
            });
        } finally {
            fclose($handle);
        }
    }

    /**
     * Parse une chaîne M3U en mémoire (pratique pour les tests et aperçus).
     *
     * @return Generator<int, ParsedM3uEntry>
     */
    public function parseString(string $content): Generator
    {
        $lines = preg_split('/\r\n|\r|\n/', $content) ?: [];
        $index = 0;
        $total = count($lines);

        yield from $this->parseLines(function () use (&$index, $total, $lines): ?string {
            if ($index >= $total) {
                return null;
            }

            return $lines[$index++];
        });
    }

    /**
     * @param  callable(): ?string  $nextLine
     * @return Generator<int, ParsedM3uEntry>
     */
    private function parseLines(callable $nextLine): Generator
    {
        $pendingExtinf = null;
        $pendingUserAgent = null;
        $pendingReferrer = null;

        while (($rawLine = $nextLine()) !== null) {
            $line = trim($rawLine);

            if ($line === '' || str_starts_with($line, '#EXTM3U')) {
                continue;
            }

            if (str_starts_with($line, '#EXTINF:')) {
                $pendingExtinf = $line;
                $pendingUserAgent = null;
                $pendingReferrer = null;

                continue;
            }

            if (str_starts_with($line, '#EXTVLCOPT:')) {
                $opt = substr($line, strlen('#EXTVLCOPT:'));
                if (stripos($opt, 'http-user-agent=') === 0) {
                    $pendingUserAgent = trim(substr($opt, strlen('http-user-agent=')));
                } elseif (stripos($opt, 'http-referrer=') === 0) {
                    $pendingReferrer = trim(substr($opt, strlen('http-referrer=')));
                }

                continue;
            }

            if (str_starts_with($line, '#')) {
                continue;
            }

            // URL du flux (uniquement http:// ou https://)
            if ($pendingExtinf !== null && $this->isAllowedStreamUrl($line)) {
                yield $this->buildEntry($pendingExtinf, $line, $pendingUserAgent, $pendingReferrer);
            }

            $pendingExtinf = null;
            $pendingUserAgent = null;
            $pendingReferrer = null;
        }
    }

    private function buildEntry(
        string $extinfLine,
        string $streamUrl,
        ?string $userAgent,
        ?string $referrer,
    ): ParsedM3uEntry {
        // Sépare les attributs de l'en-tête et le titre après la dernière virgule hors guillemets
        [$metaPart, $rawTitle] = $this->splitExtinf($extinfLine);

        $attributes = $this->extractAttributes($metaPart);

        $tvgId = $this->nullIfEmpty($attributes['tvg-id'] ?? null);
        $logo = $this->nullIfEmpty($attributes['tvg-logo'] ?? null);
        $language = $this->nullIfEmpty($attributes['tvg-language'] ?? null);

        // Catégories multiples séparées par ';' dans iptv-org/iptv
        $rawGroup = $this->nullIfEmpty($attributes['group-title'] ?? null);
        $groups = $rawGroup !== null
            ? array_values(array_filter(array_map('trim', explode(';', $rawGroup))))
            : ['Undefined'];

        if ($groups === []) {
            $groups = ['Undefined'];
        }

        // Pays : tvg-country ou extrait depuis tvg-id (ex: RTI1.ci@SD -> CI)
        $country = $this->extractCountry($attributes['tvg-country'] ?? null, $tvgId);

        // Titre : extraction qualité (1080p) et flags [Geo-blocked] / [Not 24/7]
        $sourceName = trim($rawTitle) !== '' ? trim($rawTitle) : ($attributes['tvg-name'] ?? 'Chaîne sans nom');
        [$displayName, $quality, $isGeoBlocked, $isNot247] = $this->parseTitle($sourceName);

        return new ParsedM3uEntry(
            streamUrl: $streamUrl,
            sourceName: mb_substr($sourceName, 0, 191),
            displayName: mb_substr($displayName !== '' ? $displayName : $sourceName, 0, 191),
            tvgId: $tvgId !== null ? mb_substr($tvgId, 0, 191) : null,
            logo: $logo !== null ? mb_substr($logo, 0, 1000) : null,
            groups: $groups,
            country: $country,
            language: $language !== null ? mb_substr($language, 0, 30) : null,
            quality: $quality,
            isGeoBlocked: $isGeoBlocked,
            isNot247: $isNot247,
            httpUserAgent: $userAgent !== null ? mb_substr($userAgent, 0, 500) : null,
            httpReferrer: $referrer !== null ? mb_substr($referrer, 0, 1000) : null,
        );
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function splitExtinf(string $line): array
    {
        $inQuotes = false;
        $length = strlen($line);

        for ($i = 0; $i < $length; $i++) {
            $char = $line[$i];
            if ($char === '"') {
                $inQuotes = ! $inQuotes;
            } elseif ($char === ',' && ! $inQuotes) {
                return [substr($line, 0, $i), substr($line, $i + 1)];
            }
        }

        return [$line, ''];
    }

    /**
     * @return array<string, string>
     */
    private function extractAttributes(string $metaPart): array
    {
        $attributes = [];
        if (preg_match_all('/([a-zA-Z0-9\-]+)="([^"]*)"/', $metaPart, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $attributes[strtolower($match[1])] = trim($match[2]);
            }
        }

        return $attributes;
    }

    private function extractCountry(?string $tvgCountry, ?string $tvgId): ?string
    {
        if (filled($tvgCountry)) {
            $first = trim(explode(';', $tvgCountry)[0]);
            if (strlen($first) >= 2 && strlen($first) <= 10) {
                return strtoupper($first);
            }
        }

        // Format iptv-org : "RTI1.ci@SD" ou "France24.fr"
        if ($tvgId !== null && preg_match('/\.([a-zA-Z]{2})(?:@|$)/', $tvgId, $match)) {
            return strtoupper($match[1]);
        }

        return null;
    }

    /**
     * @return array{0: string, 1: ?string, 2: bool, 3: bool}
     */
    private function parseTitle(string $title): array
    {
        $clean = trim($title);
        $isGeoBlocked = false;
        $isNot247 = false;
        $quality = null;

        // Extraire tous les crochets [Geo-blocked], [Not 24/7], etc.
        if (preg_match_all('/\s*\[([^\]]+)\]/', $clean, $bracketMatches)) {
            foreach ($bracketMatches[1] as $label) {
                $lower = strtolower(trim($label));
                if (str_contains($lower, 'geo-blocked') || str_contains($lower, 'geoblocked')) {
                    $isGeoBlocked = true;
                }
                if (str_contains($lower, 'not 24/7')) {
                    $isNot247 = true;
                }
            }
            $clean = trim((string) preg_replace('/\s*\[[^\]]+\]/', '', $clean));
        }

        // Extraire la qualité entre parenthèses ex. (1080p), (720p), (576i)
        if (preg_match('/\s*\(([0-9]{3,4}[pi])\)\s*$/i', $clean, $qualityMatch)) {
            $quality = strtolower($qualityMatch[1]);
            $clean = trim((string) preg_replace('/\s*\([0-9]{3,4}[pi]\)\s*$/i', '', $clean));
        }

        return [$clean, $quality, $isGeoBlocked, $isNot247];
    }

    private function nullIfEmpty(?string $value): ?string
    {
        $trimmed = $value !== null ? trim($value) : '';

        return $trimmed === '' ? null : $trimmed;
    }

    private function isAllowedStreamUrl(string $url): bool
    {
        if (! filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true);
    }
}
