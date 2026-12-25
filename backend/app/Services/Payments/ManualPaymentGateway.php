<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\PaymentStatus;
use App\Models\AppSetting;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Http\Request;

class ManualPaymentGateway implements PaymentGatewayInterface
{
    public function code(): string
    {
        return 'manual';
    }

    public function initiate(User $user, Plan $plan, array $metadata = []): array
    {
        $payment = Payment::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'amount_fcfa' => $plan->price_fcfa,
            'currency' => (string) AppSetting::getValue('currency', 'XOF'),
            'provider' => $this->code(),
            'status' => PaymentStatus::Pending,
            'metadata' => $metadata,
        ]);

        return [
            'payment_id' => $payment->id,
            'provider' => $this->code(),
            'amount_fcfa' => $payment->amount_fcfa,
            'currency' => $payment->currency,
            'instructions' => (string) AppSetting::getValue('payment_instructions', ''),
        ];
    }

    public function handleWebhook(Request $request): ?Payment
    {
        return null;
    }
}
