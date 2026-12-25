<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        RateLimiter::for('visio-auth', function (Request $request) {
            $phone = (string) $request->input('phone', '');

            return Limit::perMinute(10)->by($request->ip().'|'.$phone);
        });

        RateLimiter::for('visio-parental', function (Request $request) {
            return Limit::perMinute(6)->by((string) ($request->user()?->id ?? $request->ip()));
        });
    }
}
