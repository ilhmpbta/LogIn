<?php

namespace App\Services\LogIngestion\Parsers;

use App\DataObjects\NormalizedLogDTO;
use App\Services\LogIngestion\LogParserInterface;
use Illuminate\Support\Str;

class AuthLogParser implements LogParserInterface
{
    public function sourceType(): string
    {
        return 'auth_log';
    }

    public function parse(string $rawLine): NormalizedLogDTO
    {
        $line = $rawLine;
        $sourceServer = '';
        $attemptedUser = null;
        $sourceIp = '';
        $eventType = 'auth_event';
        $severity = 'LOW';

        if (preg_match('/^\S+/', $line, $matches)) {
            $sourceServer = $matches[0];
        }

        if (preg_match('/Failed password for (?:invalid user )?(\S+) from ([\d.]+)/i', $line, $matches)) {
            $attemptedUser = $matches[1];
            $sourceIp = $matches[2];
            $eventType = 'ssh_login_failure';
            $severity = 'HIGH';
        } elseif (preg_match('/Accepted (?:password|publickey) for (\S+) from ([\d.]+)/i', $line, $matches)) {
            $attemptedUser = $matches[1];
            $sourceIp = $matches[2];
            $eventType = 'ssh_login_success';
            $severity = 'LOW';
        } elseif (preg_match('/pam_unix\(sshd:auth\): authentication failure.*user=(\S+)/i', $line, $matches)) {
            $attemptedUser = $matches[1];
            $eventType = 'pam_auth_failure';
            $severity = 'MEDIUM';
        }

        $metadata = [];
        if ($attemptedUser !== null) {
            $metadata['attempted_user'] = $attemptedUser;
        }

        return new NormalizedLogDTO(
            id: (string) Str::uuid(),
            timestamp: now()->toIso8601String(),
            source_server: $sourceServer,
            log_type: 'auth_log',
            severity: $severity,
            source_ip: $sourceIp,
            destination_port: 0,
            event_type: $eventType,
            raw_message: $rawLine,
            metadata: $metadata,
        );
    }
}
