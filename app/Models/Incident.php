<?php

namespace App\Models;

use App\Services\Correlation\IncidentIdGenerator;
use Illuminate\Database\Eloquent\Model;

class Incident extends Model
{
    protected $fillable = [
        'incident_id',
        'title',
        'severity',
        'status',
        'target_server',
        'attacker_ip',
        'triggered_rule_id',
        'log_count_in_window',
        'first_seen',
        'last_seen',
        'logs_summary',
    ];

    protected $primaryKey = 'incident_id';

    protected $keyType = 'string';

    public $incrementing = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'logs_summary' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Incident $incident): void {
            if (! $incident->incident_id) {
                $incident->incident_id = IncidentIdGenerator::next();
            }
        });
    }
}
