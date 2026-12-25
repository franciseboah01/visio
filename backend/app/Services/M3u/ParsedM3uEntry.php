<?php

namespace App\Services\M3u;

readonly class ParsedM3uEntry
{
    /**
     * @param  list<string>  $groups
     */
    public function __construct(
        public string $streamUrl,
        public string $sourceName,
        public string $displayName,
        public ?string $tvgId,
        public ?string $logo,
        public array $groups,
        public ?string $country,
        public ?string $language,
        public ?string $quality,
        public bool $isGeoBlocked,
        public bool $isNot247,
        public ?string $httpUserAgent,
        public ?string $httpReferrer,
    ) {}

    public function primaryGroup(): string
    {
        return $this->groups[0] ?? 'Undefined';
    }

    public function externalHash(): string
    {
        return hash('sha256', $this->streamUrl);
    }
}
