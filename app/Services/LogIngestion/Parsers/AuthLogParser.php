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
        $destinationPort = 0;
        $eventType = 'AUTH_EVENT';
        $severity = 'LOW';
        $command = null;

        if (preg_match('/Failed password for (?:invalid user )?(\S+) from ([\d.]+)/i', $line, $matches)) {
            $attemptedUser = $matches[1];
            $sourceIp = $matches[2];
            $destinationPort = 22;
            $eventType = 'SSH_LOGIN_FAILED';
            $severity = 'HIGH';
        } elseif (preg_match('/Accepted (?:password|publickey) for (\S+) from ([\d.]+)/i', $line, $matches)) {
            $attemptedUser = $matches[1];
            $sourceIp = $matches[2];
            $destinationPort = 22;
            $eventType = 'SSH_LOGIN_SUCCESS';
            $severity = 'LOW';
        } elseif (preg_match('/pam_unix\(sshd:auth\): authentication failure.*user=(\S+)/i', $line, $matches)) {
            $attemptedUser = $matches[1];
            $destinationPort = 22;
            $eventType = 'SSH_LOGIN_FAILED';
            $severity = 'HIGH';
        } elseif (preg_match('/sudo:\s+(\S+)\s*:.*COMMAND=(.+)$/i', $line, $matches)) {
            $attemptedUser = $matches[1];
            $eventType = 'SUDO_COMMAND';
            $severity = 'MEDIUM';
            $command = trim($matches[2]);
        }

        $metadata = [];
        if ($attemptedUser !== null) {
            $metadata['attempted_user'] = $attemptedUser;
        }
        if ($command !== null) {
            $metadata['command'] = $command;
        }

        return new NormalizedLogDTO(
            id: (string) Str::uuid(),
            timestamp: now()->toIso8601String(),
            source_server: $sourceServer,
            log_type: 'auth_log',
            severity: $severity,
            source_ip: $sourceIp,
            destination_port: $destinationPort,
            event_type: $eventType,
            raw_message: $rawLine,
            metadata: $metadata,
        );
    }
}
