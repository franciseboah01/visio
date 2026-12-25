<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\AppSetting;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SubscriptionService
{
    /**
     * Démarre la période d'essai gratuit à l'inscription si trial_days > 0 et non encore utilisée.
     */
    public function startTrialIfEligible(User $user): ?Subscription
    {
        $trialDays = AppSetting::trialDays();

        if ($trialDays <= 0 || $user->trial_used_at !== null) {
            return null;
        }

        return DB::transaction(function () use ($user, $trialDays): Subscription {
            $now = now();

            $user->forceFill(['trial_used_at' => $now])->save();

            return $user->subscriptions()->create([
                'plan_id' => null,
                'status' => SubscriptionStatus::Trial,
                'starts_at' => $now,
                'ends_at' => $now->copy()->addDays($trialDays),
                'grace_ends_at' => null,
                'notes' => "Essai gratuit de {$trialDays} jour(s) à l'inscription.",
            ]);
        });
    }

    /**
     * Active ou renouvelle un abonnement payant pour un client (manuel par admin ou paiement Mobile Money).
     */
    public function activatePlan(
        User $user,
        Plan $plan,
        ?User $activatedBy = null,
        string $provider = 'manual',
        ?string $providerReference = null,
        ?string $notes = null,
        ?int $customAmountFcfa = null,
    ): Subscription {
        return DB::transaction(function () use (
            $user,
            $plan,
            $activatedBy,
            $provider,
            $providerReference,
            $notes,
            $customAmountFcfa
        ): Subscription {
            $now = now();
            $graceDays = AppSetting::graceDays();

            // Si le client a déjà un abonnement actif non expiré, on prolonge depuis sa date de fin.
            $current = $user->latestSubscription;
            $baseStart = ($current && $current->status === SubscriptionStatus::Active && $current->ends_at->isFuture())
                ? $current->ends_at->copy()
                : $now->copy();

            // Marquer l'ancien abonnement courant comme expiré s'il est encore en trial/grace/active
            if ($current && in_array($current->status, [
                SubscriptionStatus::Trial,
                SubscriptionStatus::Active,
                SubscriptionStatus::GracePeriod,
            ], true)) {
                $current->update(['status' => SubscriptionStatus::Expired]);
            }

            $endsAt = $baseStart->copy()->addDays($plan->duration_days);
            $graceEndsAt = $graceDays > 0 ? $endsAt->copy()->addDays($graceDays) : null;

            $subscription = $user->subscriptions()->create([
                'plan_id' => $plan->id,
                'status' => SubscriptionStatus::Active,
                'starts_at' => $now,
                'ends_at' => $endsAt,
                'grace_ends_at' => $graceEndsAt,
                'activated_by' => $activatedBy?->id,
                'notes' => $notes,
            ]);

            Payment::create([
                'user_id' => $user->id,
                'subscription_id' => $subscription->id,
                'plan_id' => $plan->id,
                'amount_fcfa' => $customAmountFcfa ?? $plan->price_fcfa,
                'currency' => (string) AppSetting::getValue('currency', 'XOF'),
                'provider' => $provider,
                'provider_reference' => $providerReference,
                'status' => PaymentStatus::Paid,
                'paid_at' => $now,
            ]);

            return $subscription;
        });
    }

    /**
     * Prolonge manuellement un abonnement existant de N jours supplémentaires.
     */
    public function extendByDays(Subscription $subscription, int $days, ?string $reason = null): Subscription
    {
        $graceDays = AppSetting::graceDays();
        $base = $subscription->ends_at->isFuture() ? $subscription->ends_at->copy() : now();
        $newEndsAt = $base->addDays($days);

        $subscription->update([
            'status' => $subscription->plan_id ? SubscriptionStatus::Active : SubscriptionStatus::Trial,
            'ends_at' => $newEndsAt,
            'grace_ends_at' => ($subscription->plan_id && $graceDays > 0)
                ? $newEndsAt->copy()->addDays($graceDays)
                : null,
            'notes' => trim(($subscription->notes ? $subscription->notes."\n" : '')."Prolongé de {$days} jour(s)".($reason ? " : {$reason}" : '')),
        ]);

        return $subscription->refresh();
    }

    /**
     * Synchronise les statuts des abonnements échus (trial -> expired, active -> grace_period -> expired).
     *
     * @return array{trials_expired: int, moved_to_grace: int, actives_expired: int, grace_expired: int}
     */
    public function syncStatuses(): array
    {
        $now = now();
        $graceDays = AppSetting::graceDays();

        // 1. Essais expirés -> expired
        $trialsExpired = Subscription::where('status', SubscriptionStatus::Trial)
            ->where('ends_at', '<=', $now)
            ->update(['status' => SubscriptionStatus::Expired]);

        // 2. Actifs expirés -> grace_period (si grace_ends_at futur) ou expired
        $movedToGrace = 0;
        $activesExpired = 0;

        Subscription::where('status', SubscriptionStatus::Active)
            ->where('ends_at', '<=', $now)
            ->chunkById(200, function ($subscriptions) use ($now, $graceDays, &$movedToGrace, &$activesExpired): void {
                foreach ($subscriptions as $sub) {
                    $graceEndsAt = $sub->grace_ends_at
                        ?? ($graceDays > 0 ? $sub->ends_at->copy()->addDays($graceDays) : null);

                    if ($graceEndsAt && $graceEndsAt->isFuture()) {
                        $sub->update([
                            'status' => SubscriptionStatus::GracePeriod,
                            'grace_ends_at' => $graceEndsAt,
                        ]);
                        $movedToGrace++;
                    } else {
                        $sub->update(['status' => SubscriptionStatus::Expired]);
                        $activesExpired++;
                    }
                }
            });

        // 3. Prolongations (grace_period) échues -> expired
        $graceExpired = Subscription::where('status', SubscriptionStatus::GracePeriod)
            ->where(function ($query) use ($now): void {
                $query->whereNull('grace_ends_at')
                    ->orWhere('grace_ends_at', '<=', $now);
            })
            ->update(['status' => SubscriptionStatus::Expired]);

        return [
            'trials_expired' => $trialsExpired,
            'moved_to_grace' => $movedToGrace,
            'actives_expired' => $activesExpired,
            'grace_expired' => $graceExpired,
        ];
    }
}
