<?php

namespace Tests\Feature\Ingestion;

use App\Jobs\AnalyzeIncidentJob;
use App\Models\Incident;
use Database\Seeders\RuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class TelemetryToIncidentTest extends TestCase
{
    use RefreshDatabase;

    public function test_raw_ssh_failures_create_one_incident_and_queue_the_agent(): void
    {
        config()->set('services.ingestion.token', 'test-agent-secret');
        Queue::fake([AnalyzeIncidentJob::class]);
        $this->seed(RuleSeeder::class);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $second = str_pad((string) (($attempt - 1) * 10), 2, '0', STR_PAD_LEFT);

            $this->withHeader('X-Agent-Token', 'test-agent-secret')
                ->postJson('/api/telemetry/logs', [
                    'host' => 'auth-srv-01',
                    'source' => 'auth.log',
                    'payload' => "Oct 17 12:00:{$second} auth-srv-01 sshd[123]: Failed password for root from 203.0.113.10 port 22222 ssh2",
                    'timestamp' => "2026-10-17T12:00:{$second}+00:00",
                ])
                ->assertAccepted();
        }

        $this->assertDatabaseCount('logs', 5);
        $this->assertDatabaseHas('incidents', [
            'triggered_rule_id' => 'RULE-SSH-01',
            'attacker_ip' => '203.0.113.10',
            'target_server' => 'auth-srv-01',
        ]);
        $this->assertSame(1, Incident::query()->where('triggered_rule_id', 'RULE-SSH-01')->count());
        Queue::assertPushedOn('agents', AnalyzeIncidentJob::class);
    }
}
