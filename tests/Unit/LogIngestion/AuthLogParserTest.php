<?php

namespace Tests\Unit\LogIngestion;

use App\Services\LogIngestion\Parsers\AuthLogParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AuthLogParserTest extends TestCase
{
    #[DataProvider('authLogProvider')]
    public function test_it_normalizes_auth_events(string $line, string $eventType, string $severity, int $destinationPort): void
    {
        $log = (new AuthLogParser)->parse($line);

        $this->assertSame('auth_log', $log->log_type);
        $this->assertSame($eventType, $log->event_type);
        $this->assertSame($severity, $log->severity);
        $this->assertSame($destinationPort, $log->destination_port);
        $this->assertSame('', $log->source_server);
    }

    public function test_it_extracts_the_attempted_user_and_command(): void
    {
        $log = (new AuthLogParser)->parse(
            'ts auth-srv-01 sudo: deploy : TTY=pts/0 ; PWD=/home/deploy ; USER=root ; COMMAND=/usr/bin/cat /etc/shadow'
        );

        $this->assertSame('SUDO_COMMAND', $log->event_type);
        $this->assertSame('deploy', $log->metadata['attempted_user']);
        $this->assertSame('/usr/bin/cat /etc/shadow', $log->metadata['command']);
    }

    /**
     * @return array<string, array{line: string, eventType: string, severity: string, destinationPort: int}>
     */
    public static function authLogProvider(): array
    {
        return [
            'failed SSH login' => [
                'line' => 'Oct 17 12:00:00 auth-srv-01 sshd[123]: Failed password for root from 203.0.113.10 port 22222 ssh2',
                'eventType' => 'SSH_LOGIN_FAILED',
                'severity' => 'HIGH',
                'destinationPort' => 22,
            ],
            'accepted SSH login' => [
                'line' => 'Oct 17 12:01:00 auth-srv-01 sshd[124]: Accepted publickey for deploy from 203.0.113.11 port 33333 ssh2',
                'eventType' => 'SSH_LOGIN_SUCCESS',
                'severity' => 'LOW',
                'destinationPort' => 22,
            ],
            'PAM authentication failure' => [
                'line' => 'Oct 17 12:02:00 auth-srv-01 sshd[125]: pam_unix(sshd:auth): authentication failure; user=root',
                'eventType' => 'SSH_LOGIN_FAILED',
                'severity' => 'HIGH',
                'destinationPort' => 22,
            ],
            'sudo command' => [
                'line' => 'Oct 17 12:03:00 auth-srv-01 sudo: deploy : TTY=pts/0 ; USER=root ; COMMAND=/bin/systemctl restart nginx',
                'eventType' => 'SUDO_COMMAND',
                'severity' => 'MEDIUM',
                'destinationPort' => 0,
            ],
        ];
    }
}
