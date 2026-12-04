<?php

namespace App\Services\LogIngestion\Parsers;

use App\DataObjects\NormalizedLogDTO;
use App\Services\LogIngestion\LogParserInterface;
use Illuminate\Support\Str;

class NginxLogParser implements LogParserInterface
{
    public function sourceType(): string
    {
        return 'nginx';
    }

    public function parse(string $rawLine): NormalizedLogDTO
    {
        $line = $rawLine;
        $sourceServer = '';
        $sourceIp = '';
        $destinationPort = 80;
        $eventType = 'http_request';
        $severity = 'LOW';
        $metadata = [];

        // Nginx error log:
        // 2026/01/10 08:12:34 [error] 1234#0: *1 client 10.0.0.5, server: _, request: "GET / HTTP/1.1", host: "example.com"
        if (preg_match('/\[(error|warn|crit|alert|emerg)\]\s+\d+#\d+:\s*\*\d+\s+client\s+([\d.]+)/i', $line, $matches)) {
            $sourceIp = $matches[2];
            $eventType = 'nginx_error';
            $severity = match (strtolower($matches[1])) {
                'emerg', 'alert', 'crit' => 'CRITICAL',
                'error' => 'HIGH',
                'warn' => 'MEDIUM',
                default => 'LOW',
            };
            if (preg_match('/server:\s+(\S+)/', $line, $server)) {
                $sourceServer = $server[1];
            }
        } elseif (preg_match('/^([\d.]+)\s/', $line, $matches)) {
            // Nginx access log:
            // 10.0.0.5 - - [10/Jan/2026:08:12:34 +0000] "GET /api/login HTTP/1.1" 401 128 "-" "curl/7.0"
            $sourceIp = $matches[1];

            if (preg_match('/"([A-Z]+)\s+(\S+)\s+HTTP\/[\d.]+"\s+(\d{3})/', $line, $request)) {
                $eventType = $request[1].' '.$request[2];
                $status = (int) $request[3];
                $severity = match (true) {
                    $status >= 500 => 'HIGH',
                    $status >= 400 => 'MEDIUM',
                    default => 'LOW',
                };
            }

            // default to the standard HTTP port.
            $destinationPort = 80;
        }

        return new NormalizedLogDTO(
            id: (string) Str::uuid(),
            timestamp: now()->toIso8601String(),
            source_server: $sourceServer,
            log_type: 'application_log',
            severity: $severity,
            source_ip: $sourceIp,
            destination_port: $destinationPort,
            event_type: $eventType,
            raw_message: $rawLine,
            metadata: $metadata,
        );
    }
}
