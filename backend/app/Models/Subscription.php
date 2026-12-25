<?php

namespace App\Models;

use App\Enums\SubscriptionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subscription extends Model
{
    protected $fillable = [
        'user_id',
        'plan_id',
        'status',
        'starts_at',
        'ends_at',
        'grace_ends_at',
        'activated_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'status' => SubscriptionStatus::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'grace_ends_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function activator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'activated_by');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function canWatch(): bool
    {
        if (! $this->status?->canWatch()) {
            return false;
        }

        $now = now();

        return match ($this->status) {
            SubscriptionStatus::Trial, SubscriptionStatus::Active => $this->ends_at->isFuture(),
            SubscriptionStatus::GracePeriod => $this->grace_ends_at !== null && $this->grace_ends_at->isFuture(),
            default => false,
        };
    }

    public function daysRemaining(): int
    {
        $target = $this->status === SubscriptionStatus::GracePeriod
            ? $this->grace_ends_at
            : $this->ends_at;

        if (! $target || $target->isPast()) {
            return 0;
        }

        return (int) ceil(now()->diffInHours($target) / 24);
    }
}
