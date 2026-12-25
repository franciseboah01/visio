<?php

namespace App\Exceptions;

use App\Models\UserDevice;
use Illuminate\Support\Collection;
use RuntimeException;

class DeviceLimitException extends RuntimeException
{
    /**
     * @param  Collection<int, UserDevice>  $activeDevices
     */
    public function __construct(
        public readonly int $maxDevices,
        public readonly Collection $activeDevices,
    ) {
        parent::__construct("Limite de {$maxDevices} appareils connectés simultanément atteinte.");
    }
}
