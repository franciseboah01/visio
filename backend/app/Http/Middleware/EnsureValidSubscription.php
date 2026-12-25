<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureValidSubscription
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->canWatch()) {
            $latest = $user?->latestSubscription;

            return response()->json([
                'code' => 'SUBSCRIPTION_REQUIRED',
                'message' => 'Votre abonnement est expiré ou inactif. Veuillez renouveler pour accéder aux chaînes.',
                'subscription_status' => $latest?->status?->value ?? 'none',
            ], 403);
        }

        return $next($request);
    }
}
