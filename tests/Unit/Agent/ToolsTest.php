<?php

namespace Tests\Unit\Agent;

use App\Models\BannedIp;
use App\Models\Incident;
use App\Models\Log;
use App\Services\Agent\Tools\BlockIpTool;
use App\Services\Agent\Tools\CheckFirewallRulesTool;
use App\Services\Agent\Tools\NotifyOncallTool;
use App\Services\Agent\Tools\QueryAuthLogsTool;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Tests\TestCase;

class ToolsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Tool names must match the frontend contract verbatim.
     */
    public function test_all_tools_have_canonical_names(): void
    {
        $tools = [
            new QueryAuthLogsTool,
            new CheckFirewallRulesTool,
            new BlockIpTool,
            new NotifyOncallTool,
        ];

        $names = array_map(fn ($t) => $t->name(), $tools);

        $this->assertSame([
            'query_auth_logs',
            'check_firewall_rules',
            'block_ip',
            'notify_oncall',
        ], $names);
    }

    public function test_query_auth_logs_returns_real_window_counts(): void
    {
        $this->createAuthLog('1.2.3.4', 'SSH_LOGIN_FAILED', 'root', now()->subMinute()->toIso8601String());
        $this->createAuthLog('1.2.3.4', 'SSH_LOGIN_FAILED', 'deploy', now()->subMinutes(2)->toIso8601String());
        $this->createAuthLog('1.2.3.4', 'SSH_LOGIN_SUCCESS', 'root', now()->subMinutes(3)->toIso8601String());
        $this->createAuthLog('1.2.3.4', 'SSH_LOGIN_FAILED', 'old', now()->subHours(2)->toIso8601String());

        $result = (new QueryAuthLogsTool)->handle(source_ip: '1.2.3.4', since: '5m');

        $decoded = json_decode($result, true);

        $this->assertTrue($decoded['success']);
        $this->assertSame('1.2.3.4', $decoded['source_ip']);
        $this->assertSame('5m', $decoded['window']);
        $this->assertSame(2, $decoded['failed_attempts']);
        $this->assertSame(1, $decoded['successful_logins']);
        $this->assertSame(['root', 'deploy'], $decoded['attempted_users']);
        $this->assertArrayHasKey('from', $decoded);
        $this->assertArrayHasKey('to', $decoded);
    }

    public function test_query_auth_logs_rejects_an_invalid_window(): void
    {
        $result = (new QueryAuthLogsTool)->handle(source_ip: '1.2.3.4', since: 'later');

        $decoded = json_decode($result, true);

        $this->assertFalse($decoded['success']);
        $this->assertStringContainsString('Invalid time window', $decoded['error']);
    }

    public function test_check_firewall_rules_returns_the_active_ban(): void
    {
        BannedIp::create([
            'ip_address' => '1.2.3.4',
            'reason' => 'ssh-bruteforce',
            'banned_at' => now(),
            'expires_at' => now()->addHour(),
        ]);

        $result = (new CheckFirewallRulesTool)->handle(ip: '1.2.3.4');

        $decoded = json_decode($result, true);

        $this->assertTrue($decoded['success']);
        $this->assertTrue($decoded['is_blocked']);
        $this->assertSame('ssh-bruteforce', $decoded['existing_rule']['reason']);
    }

    public function test_check_firewall_rules_ignores_an_expired_ban(): void
    {
        BannedIp::create([
            'ip_address' => '1.2.3.4',
            'reason' => 'ssh-bruteforce',
            'banned_at' => now()->subDays(2),
            'expires_at' => now()->subDay(),
        ]);

        $result = (new CheckFirewallRulesTool)->handle(ip: '1.2.3.4');

        $decoded = json_decode($result, true);

        $this->assertTrue($decoded['success']);
        $this->assertFalse($decoded['is_blocked']);
        $this->assertNull($decoded['existing_rule']);
    }

    public function test_block_ip_tool_runs_the_wrapper_and_records_the_ban(): void
    {
        $incident = $this->createIncident();

        Process::fake([
            '*' => Process::result(output: '', exitCode: 0),
        ]);

        $result = (new BlockIpTool($incident->incident_id))->handle(
            ip: '1.2.3.4',
            duration_seconds: 3600,
            reason: 'ssh-bruteforce',
        );

        $decoded = json_decode($result, true);

        $this->assertTrue($decoded['success']);
        $this->assertSame('1.2.3.4', $decoded['ip']);
        $this->assertSame(3600, $decoded['duration_secs']);
        $this->assertDatabaseHas('banned_ips', [
            'ip_address' => '1.2.3.4',
            'reason' => 'ssh-bruteforce',
            'incident_id' => $incident->incident_id,
        ]);

        Process::assertRan(fn ($process): bool => $process->command === ['sudo', '/usr/local/bin/logIn-block-ip', '1.2.3.4']);
    }

    public function test_block_ip_tool_does_not_record_a_ban_when_the_wrapper_fails(): void
    {
        Process::fake([
            '*' => Process::result(errorOutput: 'denied', exitCode: 1),
        ]);

        $result = (new BlockIpTool)->handle(
            ip: '1.2.3.4',
            duration_seconds: 3600,
            reason: 'ssh-bruteforce',
        );

        $decoded = json_decode($result, true);

        $this->assertFalse($decoded['success']);
        $this->assertDatabaseCount('banned_ips', 0);
    }

    public function test_block_ip_tool_rejects_invalid_ip(): void
    {
        $tool = new BlockIpTool;

        $result = $tool->handle(
            ip: 'not-an-ip',
            duration_seconds: 3600,
            reason: 'test',
        );

        $decoded = json_decode($result, true);

        $this->assertFalse($decoded['success']);
        $this->assertStringContainsString('Invalid', $decoded['error']);
    }

    public function test_notify_oncall_tool_returns_success(): void
    {
        $result = (new NotifyOncallTool)->handle(
            severity: 'CRITICAL',
            incident_id: 'inc-1',
        );

        $decoded = json_decode($result, true);

        $this->assertTrue($decoded['success']);
        $this->assertTrue($decoded['dispatched']);
        $this->assertSame('inc-1', $decoded['incident_id']);
    }

    private function createIncident(): Incident
    {
        return Incident::create([
            'incident_id' => str_repeat('b', 32),
            'title' => 'SSH brute-force attack on auth-srv-01',
            'severity' => 'CRITICAL',
            'status' => 'NEW',
            'target_server' => 'auth-srv-01',
            'attacker_ip' => '1.2.3.4',
            'triggered_rule_id' => 'RULE-SSH-01',
            'log_count_in_window' => 5,
            'first_seen' => '2026-12-08T12:00:00+00:00',
            'last_seen' => '2026-12-08T12:01:00+00:00',
            'logs_summary' => [],
        ]);
    }

    private function createAuthLog(string $sourceIp, string $eventType, string $attemptedUser, string $timestamp): void
    {
        Log::create([
            'id' => (string) Str::uuid(),
            'timestamp' => $timestamp,
            'source_server' => 'auth-srv-01',
            'log_type' => 'auth_log',
            'severity' => $eventType === 'SSH_LOGIN_FAILED' ? 'HIGH' : 'LOW',
            'source_ip' => $sourceIp,
            'destination_port' => 22,
            'event_type' => $eventType,
            'raw_message' => "Failed password for {$attemptedUser} from {$sourceIp}",
            'metadata' => ['attempted_user' => $attemptedUser],
        ]);
    }
}
