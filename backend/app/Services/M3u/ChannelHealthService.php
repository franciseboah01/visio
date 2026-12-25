<?php

namespace App\Services\M3u;

use App\Enums\ChannelHealthStatus;
use App\Models\Channel;
use Illuminate\Support\Facades\Http;
use Throwable;

class ChannelHealthService
{
    private const DEFAULT_USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

    public function check(Channel $channel): ChannelHealthStatus
    {
        $status = ChannelHealthStatus::Offline;

        if ($this->isSafePublicHttpUrl($channel->stream_url)) {
            $headers = $channel->httpHeaders();
            if (! isset($headers['User-Agent'])) {
                $headers['User-Agent'] = self::DEFAULT_USER_AGENT;
            }

            try {
                // Requête GET en streaming : lit uniquement le début du flux pour valider une vraie playlist HLS (#EXTM3U) ou un flux vidéo
                $response = Http::timeout(8)
                    ->connectTimeout(5)
                    ->withoutVerifying()
                    ->withHeaders($headers)
                    ->withOptions([
                        'stream' => true,
                        'allow_redirects' => ['max' => 5],
                    ])
                    ->get($channel->stream_url);

                $httpCode = $response->status();
                if (($httpCode >= 200 && $httpCode < 300) || $httpCode === 206) {
                    $contentType = strtolower((string) $response->header('Content-Type'));
                    $bodyStream = $response->toPsrResponse()->getBody();
                    $snippet = $bodyStream->read(1024);
                    $bodyStream->close();

                    if ($this->isValidStreamPayload($channel->stream_url, $contentType, $snippet)) {
                        $status = ChannelHealthStatus::Online;
                    }
                }
            } catch (Throwable) {
                $status = ChannelHealthStatus::Offline;
            }
        }

        $channel->update([
            'health_status' => $status,
            'last_checked_at' => now(),
        ]);

        return $status;
    }

    /**
     * Élimine les faux "En ligne" (pages HTML d'erreur en 200 OK ou playlists vides).
     */
    private function isValidStreamPayload(string $url, string $contentType, string $snippet): bool
    {
        if (str_contains($contentType, 'text/html')) {
            return false;
        }

        $trimmed = ltrim($snippet);
        if ($trimmed === '') {
            return false;
        }

        // Si le flux est une playlist HLS (.m3u8 / .m3u ou content-type mpegurl), elle doit contenir #EXTM3U
        $path = strtolower((string) parse_url($url, PHP_URL_PATH));
        $isHls = str_ends_with($path, '.m3u8')
            || str_ends_with($path, '.m3u')
            || str_contains($contentType, 'mpegurl');

        if ($isHls) {
            return str_contains($trimmed, '#EXTM3U');
        }

        // Pour les flux directs (MPD, MPEG-TS, MP4...), rejeter les pages HTML déguisées
        if (stripos($trimmed, '<!doctype html') === 0 || stripos($trimmed, '<html') === 0) {
            return false;
        }

        return true;
    }

    /**
     * Protection anti-SSRF : autorise uniquement http/https vers une IP publique non réservée.
     */
    public function isSafePublicHttpUrl(string $url): bool
    {
        $parts = parse_url($url);
        if (! is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = (string) ($parts['host'] ?? '');

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return false;
        }

        $lowerHost = strtolower($host);
        if ($lowerHost === 'localhost' || str_ends_with($lowerHost, '.local')) {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        }

        $resolvedIp = gethostbyname($host);
        if ($resolvedIp === $host) {
            return false;
        }

        return filter_var($resolvedIp, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }
}
