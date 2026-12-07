<?php

namespace App\Services\Agent\Tools;

use App\Models\BannedIp;
use Illuminate\Support\Facades\Process;
use Prism\Prism\Tool;
use Throwable;

class BlockIpTool extends Tool
{
    public function __construct(
        private readonly ?string $incidentId = null,
    ) {
        $this->as('block_ip')
            ->for('Block a source IP at the firewall level for containment.')
            ->withStringParameter('ip', 'IPv4 or IPv6 address to block.')
            ->withNumberParameter('duration_seconds', 'Block duration in seconds (e.g. 3600).')
            ->withStringParameter('reason', 'Reason code for the block (e.g. ssh-bruteforce).')
            ->using(function (string $ip, int|float $duration_seconds, string $reason): string {
                if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
                    return (string) json_encode([
                        'success' => false,
                        'error' => 'Invalid IP format',
                    ]);
                }

                $duration = (int) $duration_seconds;

                if ($duration < 1) {
                    return (string) json_encode([
                        'success' => false,
                        'error' => 'Block duration must be at least 1 second.',
                    ]);
                }

                try {
                    $result = Process::timeout(10)->run(['sudo', '/usr/local/bin/logIn-block-ip', $ip]);

                    if (! $result->successful()) {
                        return (string) json_encode([
                            'success' => false,
                            'error' => trim($result->errorOutput()) ?: 'Firewall command failed.',
                        ]);
                    }

                    $bannedAt = now();
                    $expiresAt = $bannedAt->copy()->addSeconds($duration);

                    BannedIp::updateOrCreate(
                        ['ip_address' => $ip],
                        [
                            'reason' => trim($reason) !== '' ? trim($reason) : 'manual-block',
                            'banned_at' => $bannedAt,
                            'expires_at' => $expiresAt,
                            'incident_id' => $this->incidentId,
                        ],
                    );

                    return (string) json_encode([
                        'success' => true,
                        'ip' => $ip,
                        'duration_secs' => $duration,
                        'expires_at' => $expiresAt->toIso8601String(),
                        'message' => "Firewall rule added for {$ip}",
                    ]);
                } catch (Throwable $exception) {
                    return (string) json_encode([
                        'success' => false,
                        'error' => $exception->getMessage(),
                    ]);
                }
            });
    }
}
