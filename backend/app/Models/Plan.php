<?php

namespace App\Models;

use App\Enums\PlanCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    protected $fillable = [
        'code',
        'name',
        'duration_days',
        'price_fcfa',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'code' => PlanCode::class,
            'duration_days' => 'integer',
            'price_fcfa' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function formattedPrice(): string
    {
        return number_format($this->price_fcfa, 0, ',', ' ').' FCFA';
    }
}
