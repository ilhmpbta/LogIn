<?php

namespace App\Pipes\Correlation;

use App\Services\Correlation\CorrelationContext;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class EvaluateThresholdPipe
{
    /**
     * @param  Closure(CorrelationContext): CorrelationContext  $next
     */
    public function __invoke(CorrelationContext $context, Closure $next): CorrelationContext
    {
        foreach ($context->rules as $rule) {
            $threshold = (int) $rule->threshold;
            $windowSeconds = (int) $rule->window_seconds;

            if ($threshold <= 0 || $windowSeconds <= 0) {
                continue;
            }

            $context->rule = $rule;
            $context->windowStart = $context->now->subSeconds($windowSeconds);
            $context->windowLogs = $this->logsInWindow($context);

            if (count($context->windowLogs) < $threshold) {
                continue;
            }

            if ($this->incidentAlreadyExists($context)) {
                continue;
            }

            $context->matched = true;

            return $next($context);
        }

        return $context;
    }

    /**
     * @return array<int, array{timestamp: string, raw_message: string}>
     */
    private function logsInWindow(CorrelationContext $context): array
    {
        if (! Schema::hasTable('logs') || ! $context->rule instanceof \stdClass) {
            return [];
        }

        /** @var array<int, array{timestamp: string, raw_message: string}> $logs */
        $logs = DB::table('logs')
            ->where('source_ip', $context->attackerIp)
            ->where('log_type', $context->rule->log_type)
            ->where('event_type', $context->rule->event_type)
            ->whereBetween('timestamp', [
                $context->windowStart->toIso8601String(),
                $context->now->toIso8601String(),
            ])
            ->orderBy('timestamp')
            ->get(['timestamp', 'raw_message'])
            ->map(
                /** @return array{timestamp: string, raw_message: string} */
                fn (object $row): array => [
                    'timestamp' => (string) $row->timestamp,
                    'raw_message' => (string) ($row->raw_message ?? ''),
                ],
            )
            ->values()
            ->all();

        return $logs;
    }

    private function incidentAlreadyExists(CorrelationContext $context): bool
    {
        if (! Schema::hasTable('incidents') || ! $context->rule instanceof \stdClass) {
            return false;
        }

        return DB::table('incidents')
            ->where('triggered_rule_id', $context->rule->rule_id)
            ->where('attacker_ip', $context->attackerIp)
            ->whereNotIn('status', ['RESOLVED', 'FALSE_POSITIVE'])
            ->where('last_seen', '>=', $context->windowStart->toIso8601String())
            ->exists();
    }
}
