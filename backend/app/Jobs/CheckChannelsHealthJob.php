<?php

namespace App\Jobs;

use App\Models\Channel;
use App\Services\M3u\ChannelHealthService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class CheckChannelsHealthJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 300;

    /**
     * @param  list<int>  $channelIds
     */
    public function __construct(public readonly array $channelIds) {}

    public function handle(ChannelHealthService $healthService): void
    {
        Channel::whereIn('id', $this->channelIds)
            ->get()
            ->each(fn (Channel $channel) => $healthService->check($channel));
    }
}
