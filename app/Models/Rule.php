<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Rule extends Model
{
    protected $fillable = [
        'rule_id',
        'name',
        'severity',
        'event_type',
        'log_type',
        'threshold',
        'window_seconds',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'threshold' => 'integer',
            'window_seconds' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
