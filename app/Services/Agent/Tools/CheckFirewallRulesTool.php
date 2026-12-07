<?php

namespace App\Services\Agent\Tools;

use App\Models\BannedIp;
use Prism\Prism\Tool;

class CheckFirewallRulesTool extends Tool
{
    public function __construct()
    {
        $this->as('check_firewall_rules')
            ->for('Check whether a given IP is already blocked in the firewall.')
            ->withStringParameter('ip', 'IPv4 or IPv6 address to check.')
            ->using(function (string $ip): string {
                if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
                    return (string) json_encode([
                        'success' => false,
                        'error' => 'Invalid IP format',
                    ]);
                }

                $ban = BannedIp::query()
                    ->where('ip_address', $ip)
                    ->where(function ($query): void {
                        $query->whereNull('expires_at')
                            ->orWhere('expires_at', '>', now());
                    })
                    ->latest('banned_at')
                    ->first();

                return (string) json_encode([
                    'success' => true,
                    'ip' => $ip,
                    'is_blocked' => $ban !== null,
                    'existing_rule' => $ban ? [
                        'id' => $ban->id,
                        'reason' => $ban->reason,
                        'banned_at' => $ban->banned_at?->toIso8601String(),
                        'expires_at' => $ban->expires_at?->toIso8601String(),
                        'incident_id' => $ban->incident_id,
                    ] : null,
                ]);
            });
    }
}
