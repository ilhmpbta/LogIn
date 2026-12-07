<?php

namespace App\Services\Correlation;

use App\Models\Incident;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

class IncidentIdGenerator
{
    public static function next(): string
    {
        $date = now()->format('Ymd');
        $lock = Cache::lock("incident-seq:{$date}", 10);

        $incidentId = $lock->block(3, static function () use ($date): string {
            $last = Incident::query()
                ->where('incident_id', 'like', "inc-{$date}-%")
                ->orderByDesc('incident_id')
                ->value('incident_id');

            $sequence = is_string($last) && $last !== ''
                ? ((int) substr($last, -3)) + 1
                : 1;

            return sprintf('inc-%s-%03d', $date, $sequence);
        });

        if (! is_string($incidentId)) {
            throw new RuntimeException('Unable to generate an incident identifier.');
        }

        return $incidentId;
    }
}
