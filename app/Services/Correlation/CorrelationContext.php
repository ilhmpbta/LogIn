<?php

namespace App\Services\Correlation;

use App\DataObjects\NormalizedLogDTO;
use App\Models\Incident;
use Carbon\CarbonImmutable;
use stdClass;

class CorrelationContext
{
    /** @var array<string, mixed> */
    public array $payload;

    /** @var list<stdClass> */
    public array $rules = [];

    public ?stdClass $rule = null;

    public string $attackerIp;

    public string $targetServer;

    public CarbonImmutable $now;

    public CarbonImmutable $windowStart;

    /** @var array<int, array{timestamp: string, raw_message: string}> */
    public array $windowLogs = [];

    public ?Incident $incident = null;

    public bool $matched = false;

    public function __construct(NormalizedLogDTO $log)
    {
        $this->payload = $log->toArray();
        $this->attackerIp = $log->source_ip;
        $this->targetServer = $log->source_server;
        $this->now = $this->parseTimestamp($log->timestamp);
        $this->windowStart = $this->now;
    }

    /**
     * @return array<int, string>
     */
    public function logsSummary(): array
    {
        return collect($this->windowLogs)
            ->pluck('raw_message')
            ->filter(fn (mixed $message): bool => is_string($message) && $message !== '')
            ->unique()
            ->take(10)
            ->values()
            ->all();
    }

    public function firstSeen(): string
    {
        $first = collect($this->windowLogs)->min('timestamp');

        return is_string($first) ? $first : $this->windowStart->toIso8601String();
    }

    public function lastSeen(): string
    {
        $last = collect($this->windowLogs)->max('timestamp');

        return is_string($last) ? $last : $this->now->toIso8601String();
    }

    private function parseTimestamp(string $timestamp): CarbonImmutable
    {
        try {
            return CarbonImmutable::parse($timestamp);
        } catch (\Throwable) {
            return CarbonImmutable::now();
        }
    }
}
