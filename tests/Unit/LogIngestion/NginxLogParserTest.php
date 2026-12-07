<?php

namespace Tests\Unit\LogIngestion;

use App\Services\LogIngestion\Parsers\NginxLogParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class NginxLogParserTest extends TestCase
{
    #[DataProvider('accessLogProvider')]
    public function test_it_normalizes_access_log_status_codes(string $line, string $eventType, string $severity, int $status): void
    {
        $log = (new NginxLogParser)->parse($line);

        $this->assertSame('application_log', $log->log_type);
        $this->assertSame($eventType, $log->event_type);
        $this->assertSame($severity, $log->severity);
        $this->assertSame($status, $log->metadata['status']);
    }

    #[DataProvider('errorLogProvider')]
    public function test_it_normalizes_error_log_levels(string $line, string $severity): void
    {
        $log = (new NginxLogParser)->parse($line);

        $this->assertSame('HTTP_ERROR', $log->event_type);
        $this->assertSame($severity, $log->severity);
        $this->assertSame('application_log', $log->log_type);
    }

    /**
     * @return array<string, array{line: string, eventType: string, severity: string, status: int}>
     */
    public static function accessLogProvider(): array
    {
        return [
            'successful request' => [
                'line' => '203.0.113.10 - - [17/Oct/2026:12:00:00 +0000] "GET /health HTTP/1.1" 200 128 "-" "curl/8.0"',
                'eventType' => 'HTTP_REQUEST',
                'severity' => 'LOW',
                'status' => 200,
            ],
            'redirect' => [
                'line' => '203.0.113.10 - - [17/Oct/2026:12:00:01 +0000] "GET /old HTTP/1.1" 302 0 "-" "curl/8.0"',
                'eventType' => 'HTTP_REQUEST',
                'severity' => 'LOW',
                'status' => 302,
            ],
            'client error' => [
                'line' => '203.0.113.10 - - [17/Oct/2026:12:00:02 +0000] "GET /missing HTTP/1.1" 404 20 "-" "curl/8.0"',
                'eventType' => 'HTTP_ERROR',
                'severity' => 'MEDIUM',
                'status' => 404,
            ],
            'server error' => [
                'line' => '203.0.113.10 - - [17/Oct/2026:12:00:03 +0000] "POST /login HTTP/1.1" 503 10 "-" "curl/8.0"',
                'eventType' => 'HTTP_ERROR',
                'severity' => 'HIGH',
                'status' => 503,
            ],
        ];
    }

    /**
     * @return array<string, array{line: string, severity: string}>
     */
    public static function errorLogProvider(): array
    {
        return [
            'warn error' => [
                'line' => '2026/10/17 12:00:00 [warn] 1234#0: *1 client 203.0.113.10, server: _, request: "GET / HTTP/1.1"',
                'severity' => 'MEDIUM',
            ],
            'error' => [
                'line' => '2026/10/17 12:00:01 [error] 1234#0: *1 client 203.0.113.10, server: _, request: "GET / HTTP/1.1"',
                'severity' => 'HIGH',
            ],
            'critical error' => [
                'line' => '2026/10/17 12:00:02 [crit] 1234#0: *1 client 203.0.113.10, server: _, request: "GET / HTTP/1.1"',
                'severity' => 'CRITICAL',
            ],
        ];
    }
}
