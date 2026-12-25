<?php

namespace App\Enums;

enum SubscriptionStatus: string
{
    case Trial = 'trial';
    case Active = 'active';
    case GracePeriod = 'grace_period';
    case Expired = 'expired';
    case Suspended = 'suspended';

    public function label(): string
    {
        return match ($this) {
            self::Trial => 'Essai gratuit',
            self::Active => 'Actif',
            self::GracePeriod => 'Prolongation',
            self::Expired => 'Expiré',
            self::Suspended => 'Suspendu',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Trial => 'info',
            self::Active => 'success',
            self::GracePeriod => 'warning',
            self::Expired => 'danger',
            self::Suspended => 'gray',
        };
    }

    public function canWatch(): bool
    {
        return in_array($this, [self::Trial, self::Active, self::GracePeriod], true);
    }
}
