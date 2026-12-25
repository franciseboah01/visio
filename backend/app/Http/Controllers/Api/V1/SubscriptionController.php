<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SubscriptionController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $subscription = $user->latestSubscription()?->with('plan')->first();

        $payments = $user->payments()
            ->with('plan')
            ->latest('id')
            ->limit(20)
            ->get()
            ->map(fn (Payment $p): array => [
                'id' => $p->id,
                'plan_name' => $p->plan?->name,
                'amount_fcfa' => $p->amount_fcfa,
                'currency' => $p->currency,
                'provider' => $p->provider,
                'provider_reference' => $p->provider_reference,
                'status' => $p->status->value,
                'status_label' => $p->status->label(),
                'paid_at' => $p->paid_at?->toIso8601String(),
            ])
            ->values();

        return response()->json([
            'subscription' => $subscription ? [
                'id' => $subscription->id,
                'status' => $subscription->status->value,
                'status_label' => $subscription->status->label(),
                'plan_name' => $subscription->plan?->name ?? 'Essai gratuit',
                'starts_at' => $subscription->starts_at?->toIso8601String(),
                'ends_at' => $subscription->ends_at?->toIso8601String(),
                'grace_ends_at' => $subscription->grace_ends_at?->toIso8601String(),
                'days_remaining' => $subscription->daysRemaining(),
                'can_watch' => $subscription->canWatch(),
            ] : null,
            'payments' => $payments,
        ]);
    }
}
