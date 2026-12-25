<?php

namespace App\Services;

use App\Enums\DevicePlatform;
use App\Exceptions\DeviceLimitException;
use App\Models\AppSetting;
use App\Models\User;
use App\Models\UserDevice;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

class DeviceSessionService
{
    /**
     * Crée ou renouvelle une session appareil en respectant la limite de N appareils simultanés.
     *
     * @return array{token: string, device: UserDevice}
     *
     * @throws DeviceLimitException
     */
    public function createSession(
        User $user,
        string $deviceId,
        string $deviceName,
        DevicePlatform $platform,
        ?string $appVersion = null,
        ?string $ipAddress = null,
        ?int $replaceDeviceId = null,
    ): array {
        return DB::transaction(function () use (
            $user,
            $deviceId,
            $deviceName,
            $platform,
            $appVersion,
            $ipAddress,
            $replaceDeviceId
        ): array {
            $maxDevices = AppSetting::maxDevicesPerUser();

            // Cherche si cet appareil a déjà un enregistrement pour cet utilisateur
            $existingDevice = UserDevice::where('user_id', $user->id)
                ->where('device_id', $deviceId)
                ->lockForUpdate()
                ->first();

            // Appareils actuellement actifs (hors l'appareil courant qui se reconnecte)
            $otherActiveDevices = UserDevice::where('user_id', $user->id)
                ->whereNull('revoked_at')
                ->when($existingDevice, fn ($q) => $q->where('id', '!=', $existingDevice->id))
                ->orderBy('last_seen_at')
                ->lockForUpdate()
                ->get();

            // Si limite atteinte, vérifier si l'utilisateur a choisi un appareil à remplacer
            if ($otherActiveDevices->count() >= $maxDevices) {
                if ($replaceDeviceId !== null) {
                    $toReplace = $otherActiveDevices->firstWhere('id', $replaceDeviceId);
                    if ($toReplace instanceof UserDevice) {
                        $toReplace->revoke();
                        $otherActiveDevices = $otherActiveDevices->reject(fn (UserDevice $d) => $d->id === $toReplace->id);
                    }
                }

                if ($otherActiveDevices->count() >= $maxDevices) {
                    throw new DeviceLimitException($maxDevices, $otherActiveDevices->values());
                }
            }

            // Révoquer l'ancien token de ce même appareil s'il en avait un
            if ($existingDevice && $existingDevice->token_id) {
                PersonalAccessToken::whereKey($existingDevice->token_id)->delete();
            }

            $newToken = $user->createToken("device:{$deviceId}");
            $now = now();

            $device = UserDevice::updateOrCreate(
                [
                    'user_id' => $user->id,
                    'device_id' => $deviceId,
                ],
                [
                    'token_id' => $newToken->accessToken->id,
                    'device_name' => mb_substr($deviceName, 0, 120),
                    'platform' => $platform,
                    'app_version' => $appVersion ? mb_substr($appVersion, 0, 30) : null,
                    'ip_address' => $ipAddress,
                    'last_seen_at' => $now,
                    'revoked_at' => null,
                ]
            );

            return [
                'token' => $newToken->plainTextToken,
                'device' => $device,
            ];
        });
    }
}
