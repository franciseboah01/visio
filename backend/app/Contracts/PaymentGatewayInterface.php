<?php

namespace App\Contracts;

use App\Models\Payment;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Contrat d'abstraction pour les passerelles de paiement (Manuel en V1, Mobile Money FCFA en V2 :
 * CinetPay, FedaPay, Kkiapay, Wave, Orange Money, MTN MoMo...).
 */
interface PaymentGatewayInterface
{
    public function code(): string;

    /**
     * Initie un paiement et retourne les informations nécessaires au client (URL checkout, référence, etc.).
     *
     * @return array<string, mixed>
     */
    public function initiate(User $user, Plan $plan, array $metadata = []): array;

    /**
     * Valide et traite un webhook asynchrone de la passerelle.
     */
    public function handleWebhook(Request $request): ?Payment;
}
