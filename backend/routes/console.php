<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('visio:sync-subscriptions')->hourly();
Schedule::command('visio:sync-m3u')->twiceDaily(3, 15);
Schedule::command('visio:sync-epg')->dailyAt('04:00');
