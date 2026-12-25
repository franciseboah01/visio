<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\UserDevice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeviceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var UserDevice|null $currentDevice */
        $currentDevice = $request->attributes->get('current_device');

        $devices = $request->user()
            ->activeDevices()
            ->orderByDesc('last_seen_at')
            ->get()
            ->map(fn (UserDevice $device): array => [
                'id' => $device->id,
                'device_id' => $device->device_id,
                'device_name' => $device->device_name,
                'platform' => $device->platform->value,
                'platform_label' => $device->platform->label(),
                'app_version' => $device->app_version,
                'last_seen_at' => $device->last_seen_at?->toIso8601String(),
                'is_current' => $currentDevice !== null && $currentDevice->id === $device->id,
            ])
            ->values();

        return response()->json([
            'max_devices' => AppSetting::maxDevicesPerUser(),
            'devices' => $devices,
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $device = $request->user()
            ->activeDevices()
            ->whereKey($id)
            ->first();

        if (! $device) {
            return response()->json([
                'message' => 'Appareil introuvable.',
            ], 404);
        }

        $device->revoke();

        return response()->json([
            'message' => 'Appareil déconnecté.',
        ]);
    }
}
