<?php

namespace App\Models;

use App\Enums\FilterRuleField;
use App\Enums\FilterRuleOperator;
use App\Enums\FilterRuleType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class M3uFilterRule extends Model
{
    protected $fillable = [
        'm3u_source_id',
        'rule_type',
        'field',
        'operator',
        'value',
        'is_active',
        'priority',
    ];

    protected function casts(): array
    {
        return [
            'rule_type' => FilterRuleType::class,
            'field' => FilterRuleField::class,
            'operator' => FilterRuleOperator::class,
            'is_active' => 'boolean',
            'priority' => 'integer',
        ];
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(M3uSource::class, 'm3u_source_id');
    }
}
