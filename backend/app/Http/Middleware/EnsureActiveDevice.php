<?php

namespace App\Http\Middleware;

use App\Models\UserDevice;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveDevice
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->is_active) {
            return response()->json([
                'code' => 'ACCOUNT_DISABLED',
                'message' => 'Votre compte est désactivé. Contactez le support.',
            ], 403);
        }

        $currentToken = $user->currentAccessToken();

        if ($currentToken && isset($currentToken->id)) {
            $device = UserDevice::where('user_id', $user->id)
                ->where('token_id', $currentToken->id)
                ->whereNull('revoked_at')
                ->first();

            if (! $device) {
                return response()->json([
                    'code' => 'DEVICE_REVOKED',
                    'message' => 'Cet appareil a été déconnecté. Veuillez vous reconnecter.',
                ], 401);
            }

            // Vérifier la cohérence de X-Device-Id s'il est fourni
            $headerDeviceId = $request->header('X-Device-Id');
            if (filled($headerDeviceId) && $device->device_id !== $headerDeviceId) {
                return response()->json([
                    'code' => 'DEVICE_MISMATCH',
                    'message' => "Identifiant d'appareil invalide.",
                ], 401);
            }

            // Mise à jour throttled de last_seen_at (toutes les 5 minutes)
            if ($device->last_seen_at === null || $device->last_seen_at->lt(now()->subMinutes(5))) {
                $device->forceFill([
                    'last_seen_at' => now(),
                    'ip_address' => $request->ip(),
                ])->save();
            }

            $request->attributes->set('current_device', $device);
        }

        return $next($request);
    }
}
