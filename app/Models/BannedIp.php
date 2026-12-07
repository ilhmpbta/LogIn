<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property CarbonInterface|null $banned_at
 * @property CarbonInterface|null $expires_at
 */
class BannedIp extends Model
{
    protected $fillable = [
        'ip_address',
        'reason',
        'banned_at',
        'expires_at',
        'incident_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'banned_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Incident, $this>
     */
    public function incident(): BelongsTo
    {
        return $this->belongsTo(Incident::class, 'incident_id', 'incident_id');
    }

    public function isActive(): bool
    {
        $expiresAt = $this->expires_at;

        return $expiresAt === null || $expiresAt->isFuture();
    }
}
