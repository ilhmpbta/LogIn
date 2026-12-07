<?php

namespace App\Pipes\Correlation;

use App\DataObjects\IncidentTriggeredDataDTO;
use App\Events\IncidentTriggered;
use App\Jobs\AnalyzeIncidentJob;
use App\Models\Incident;
use App\Services\Correlation\CorrelationContext;
use App\Services\Correlation\IncidentIdGenerator;
use Closure;

class TriggerIncidentPipe
{
    /**
     * @param  Closure(CorrelationContext): CorrelationContext  $next
     */
    public function __invoke(CorrelationContext $context, Closure $next): CorrelationContext
    {
        if (! $context->matched || ! $context->rule instanceof \stdClass) {
            return $next($context);
        }

        $incident = Incident::create([
            'incident_id' => IncidentIdGenerator::next(),
            'title' => sprintf('%s on %s', (string) $context->rule->name, $context->targetServer),
            'severity' => (string) $context->rule->severity,
            'status' => 'NEW',
            'target_server' => $context->targetServer,
            'attacker_ip' => $context->attackerIp,
            'triggered_rule_id' => (string) $context->rule->rule_id,
            'log_count_in_window' => count($context->windowLogs),
            'first_seen' => $context->firstSeen(),
            'last_seen' => $context->lastSeen(),
            'logs_summary' => $context->logsSummary(),
        ]);

        $context->incident = $incident;

        event(new IncidentTriggered(
            new IncidentTriggeredDataDTO(
                incident_id: $incident->incident_id,
                title: $incident->title,
                severity: $incident->severity,
                status: $incident->status,
                target_server: $incident->target_server,
                attacker_ip: $incident->attacker_ip,
                triggered_rule_id: $incident->triggered_rule_id,
                log_count_in_window: $incident->log_count_in_window,
                first_seen: $incident->first_seen,
                last_seen: $incident->last_seen,
                logs_summary: $context->logsSummary(),
            ),
        ));

        AnalyzeIncidentJob::dispatch($incident->incident_id)->onQueue('agents');

        return $next($context);
    }
}
