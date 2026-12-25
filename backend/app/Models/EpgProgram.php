<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EpgProgram extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'tvg_id',
        'title',
        'description',
        'starts_at',
        'ends_at',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }
}
