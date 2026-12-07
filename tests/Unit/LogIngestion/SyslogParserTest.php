<?php

namespace Tests\Unit\LogIngestion;

use App\Services\LogIngestion\LogParserManager;
use App\Services\LogIngestion\Parsers\SyslogParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SyslogParserTest extends TestCase
{
    #[DataProvider('syslogProvider')]
    public function test_it_normalizes_kernel_and_firewall_lines(
        string $line,
        string $eventType,
        string $severity,
        string $logType,
        string $sourceIp,
        int $destinationPort,
    ): void {
        $log = (new SyslogParser)->parse($line);

        $this->assertSame($eventType, $log->event_type);
        $this->assertSame($severity, $log->severity);
        $this->assertSame($logType, $log->log_type);
        $this->assertSame($sourceIp, $log->source_ip);
        $this->assertSame($destinationPort, $log->destination_port);
    }

    public function test_manager_registers_the_syslog_aliases(): void
    {
        $manager = new LogParserManager;

        foreach (['system_log', 'syslog', 'kern'] as $sourceType) {
            $this->assertTrue($manager->has($sourceType));
            $this->assertSame(
                'FW_DROP',
                $manager->parse($sourceType, 'kernel: [UFW BLOCK] IN=eth0 SRC=203.0.113.10 DPT=22')->event_type,
            );
        }
    }

    /**
     * @return array<string, array{line: string, eventType: string, severity: string, logType: string, sourceIp: string, destinationPort: int}>
     */
    public static function syslogProvider(): array
    {
        return [
            'firewall drop' => [
                'line' => 'Oct 17 12:00:00 edge-fw-01 kernel: [1234.5] [UFW BLOCK] IN=eth0 SRC=203.0.113.10 DST=10.0.0.5 DPT=22',
                'eventType' => 'FW_DROP',
                'severity' => 'HIGH',
                'logType' => 'firewall_log',
                'sourceIp' => '203.0.113.10',
                'destinationPort' => 22,
            ],
            'firewall accept' => [
                'line' => 'Oct 17 12:00:01 edge-fw-01 kernel: [1234.6] [UFW ALLOW] IN=eth0 SRC=203.0.113.11 DST=10.0.0.5 DPT=443',
                'eventType' => 'FW_ACCEPT',
                'severity' => 'LOW',
                'logType' => 'firewall_log',
                'sourceIp' => '203.0.113.11',
                'destinationPort' => 443,
            ],
            'service reload' => [
                'line' => 'Oct 17 12:00:02 sys-core-01 systemd[1]: Reloaded nginx.service.',
                'eventType' => 'SERVICE_RELOAD',
                'severity' => 'MEDIUM',
                'logType' => 'system_log',
                'sourceIp' => '',
                'destinationPort' => 0,
            ],
            'generic kernel' => [
                'line' => 'Oct 17 12:00:03 sys-core-01 kernel: eth0 entered promiscuous mode',
                'eventType' => 'KERNEL',
                'severity' => 'MEDIUM',
                'logType' => 'system_log',
                'sourceIp' => '',
                'destinationPort' => 0,
            ],
        ];
    }
}
