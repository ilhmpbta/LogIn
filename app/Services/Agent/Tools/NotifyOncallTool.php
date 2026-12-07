<?php

namespace App\Services\Agent\Tools;

use Illuminate\Support\Facades\Log;
use Prism\Prism\Tool;

class NotifyOncallTool extends Tool
{
    public function __construct()
    {
        $this->as('notify_oncall')
            ->for('Dispatch a notification to the on-call SOC operator.')
            ->withStringParameter('severity', 'Incident severity: LOW, MEDIUM, HIGH, or CRITICAL.')
            ->withStringParameter('incident_id', 'The incident identifier, e.g. inc-20261017-001.')
            ->using(function (string $severity, string $incident_id): string {
                $normalizedSeverity = strtoupper($severity);

                if (! in_array($normalizedSeverity, ['LOW', 'MEDIUM', 'HIGH', 'CRITICAL'], true)) {
                    return (string) json_encode([
                        'success' => false,
                        'error' => 'Severity must be LOW, MEDIUM, HIGH, or CRITICAL.',
                    ]);
                }

                Log::channel('single')->info('[SOC] On-call notification requested', [
                    'severity' => $normalizedSeverity,
                    'incident_id' => $incident_id,
                ]);

                return (string) json_encode([
                    'success' => true,
                    'dispatched' => true,
                    'channel' => 'log',
                    'severity' => $normalizedSeverity,
                    'incident_id' => $incident_id,
                ]);
            });
    }
}
