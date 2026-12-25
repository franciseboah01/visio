<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Plan;
use Illuminate\Http\JsonResponse;

class PlanController extends Controller
{
    public function index(): JsonResponse
    {
        $plans = Plan::where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->map(fn (Plan $plan): array => [
                'id' => $plan->id,
                'code' => $plan->code->value,
                'name' => $plan->name,
                'duration_days' => $plan->duration_days,
                'price_fcfa' => $plan->price_fcfa,
                'formatted_price' => $plan->formattedPrice(),
            ])
            ->values();

        return response()->json([
            'currency' => (string) AppSetting::getValue('currency', 'XOF'),
            'trial_days' => AppSetting::trialDays(),
            'grace_days' => AppSetting::graceDays(),
            'max_devices' => AppSetting::maxDevicesPerUser(),
            'payment_instructions' => (string) AppSetting::getValue('payment_instructions', ''),
            'plans' => $plans,
        ]);
    }
}
