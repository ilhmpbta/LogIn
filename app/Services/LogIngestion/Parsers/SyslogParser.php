<?php

namespace App\Services\LogIngestion\Parsers;

use App\DataObjects\NormalizedLogDTO;
use App\Services\LogIngestion\LogParserInterface;
use Illuminate\Support\Str;

class SyslogParser implements LogParserInterface
{
    public function sourceType(): string
    {
        return 'system_log';
    }

    public function parse(string $rawLine): NormalizedLogDTO
    {
        $line = $rawLine;
        $sourceIp = $this->match('/SRC=([^\s]+)/i', $line) ?? '';
        $destinationPort = (int) ($this->match('/DPT=(\d+)/i', $line) ?? 0);
        [$eventType, $severity, $logType] = $this->classify($line);

        return new NormalizedLogDTO(
            id: (string) Str::uuid(),
            timestamp: now()->toIso8601String(),
            source_server: '',
            log_type: $logType,
            severity: $severity,
            source_ip: $sourceIp,
            destination_port: $destinationPort,
            event_type: $eventType,
            raw_message: $rawLine,
            metadata: [],
        );
    }

    /**
     * @return array{string, string, string}
     */
    private function classify(string $line): array
    {
        if (preg_match('/\b(?:UFW\s+(?:BLOCK|DENY)|DROP)\b/i', $line)) {
            return ['FW_DROP', 'HIGH', 'firewall_log'];
        }

        if (preg_match('/\b(?:UFW\s+ALLOW|ACCEPT)\b/i', $line)) {
            return ['FW_ACCEPT', 'LOW', 'firewall_log'];
        }

        if (preg_match('/\b(?:reload|reloaded)\b/i', $line)) {
            return ['SERVICE_RELOAD', 'MEDIUM', 'system_log'];
        }

        return ['KERNEL', 'MEDIUM', 'system_log'];
    }

    private function match(string $pattern, string $line): ?string
    {
        return preg_match($pattern, $line, $matches) ? $matches[1] : null;
    }
}
