<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ChannelController;
use App\Http\Controllers\Api\V1\DeviceController;
use App\Http\Controllers\Api\V1\FavoriteController;
use App\Http\Controllers\Api\V1\HistoryController;
use App\Http\Controllers\Api\V1\ParentalController;
use App\Http\Controllers\Api\V1\PlanController;
use App\Http\Controllers\Api\V1\SubscriptionController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    // Public
    Route::get('/plans', [PlanController::class, 'index']);

    Route::middleware('throttle:visio-auth')->group(function (): void {
        Route::post('/auth/register', [AuthController::class, 'register']);
        Route::post('/auth/login', [AuthController::class, 'login']);
    });

    // Authentifié + Appareil actif
    Route::middleware(['auth:sanctum', 'device.active'])->group(function (): void {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);

        Route::get('/devices', [DeviceController::class, 'index']);
        Route::delete('/devices/{id}', [DeviceController::class, 'destroy']);

        Route::get('/subscription', [SubscriptionController::class, 'show']);

        Route::post('/parental/pin', [ParentalController::class, 'setPin']);
        Route::post('/parental/verify', [ParentalController::class, 'verify'])
            ->middleware('throttle:visio-parental');

        // Accès au catalogue TV & streaming réservé aux abonnés valides (trial, active, grace_period)
        Route::middleware('subscription.valid')->group(function (): void {
            Route::get('/categories', [ChannelController::class, 'categories']);
            Route::get('/channels', [ChannelController::class, 'index']);
            Route::get('/channels/{id}/stream', [ChannelController::class, 'stream']);
            Route::get('/channels/{id}/epg', [ChannelController::class, 'epg']);

            Route::get('/favorites', [FavoriteController::class, 'index']);
            Route::post('/favorites/{channelId}', [FavoriteController::class, 'store']);
            Route::delete('/favorites/{channelId}', [FavoriteController::class, 'destroy']);

            Route::get('/history', [HistoryController::class, 'index']);
            Route::delete('/history', [HistoryController::class, 'destroy']);
        });
    });
});
