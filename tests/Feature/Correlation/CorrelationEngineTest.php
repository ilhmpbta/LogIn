<?php

namespace Tests\Feature\Correlation;

use App\DataObjects\NormalizedLogDTO;
use App\Events\IncidentTriggered;
use App\Jobs\AnalyzeIncidentJob;
use App\Models\Incident;
use App\Models\Log;
use App\Services\Correlation\CorrelationEngine;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class CorrelationEngineTest extends TestCase
{
    use RefreshDatabase;

    private CorrelationEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-10-17T12:00:00+00:00'));

        DB::table('rules')->insert([
            'rule_id' => 'RULE-SSH-01',
            'name' => 'Potential SSH Brute Force Attack',
            'severity' => 'CRITICAL',
            'event_type' => 'SSH_LOGIN_FAILED',
            'log_type' => 'auth_log',
            'threshold' => 3,
            'window_seconds' => 60,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->engine = app(CorrelationEngine::class);
    }

    public function test_it_creates_an_incident_when_the_threshold_is_breached(): void
    {
        Queue::fake();
        Event::fake();

        $this->createLog('2026-10-17T11:59:30+00:00');
        $this->createLog('2026-10-17T11:59:45+00:00');
        $this->createLog('2026-10-17T12:00:00+00:00');

        $incident = $this->engine->evaluate($this->logDto());

        $this->assertNotNull($incident);
        $this->assertSame('inc-20261017-001', $incident->incident_id);
        $this->assertSame('NEW', $incident->status);
        $this->assertSame('CRITICAL', $incident->severity);
        $this->assertSame('auth-srv-01', $incident->target_server);
        $this->assertSame('1.2.3.4', $incident->attacker_ip);
        $this->assertSame('RULE-SSH-01', $incident->triggered_rule_id);
        $this->assertSame(3, $incident->log_count_in_window);
        $this->assertSame('2026-10-17T11:59:30+00:00', $incident->first_seen);
        $this->assertSame('2026-10-17T12:00:00+00:00', $incident->last_seen);

        $this->assertDatabaseHas('incidents', [
            'incident_id' => 'inc-20261017-001',
            'status' => 'NEW',
            'triggered_rule_id' => 'RULE-SSH-01',
            'log_count_in_window' => 3,
        ]);

        Event::assertDispatched(
            IncidentTriggered::class,
            fn (IncidentTriggered $event): bool => $event->data->incident_id === 'inc-20261017-001'
                && $event->data->status === 'NEW',
        );

        Queue::assertPushedOn('agents', AnalyzeIncidentJob::class);
        Queue::assertPushed(
            AnalyzeIncidentJob::class,
            fn (AnalyzeIncidentJob $job): bool => $job->incidentId === 'inc-20261017-001',
        );
    }

    public function test_it_does_nothing_when_the_threshold_is_not_breached(): void
    {
        Queue::fake();
        Event::fake();

        $this->createLog('2026-10-17T11:59:30+00:00');
        $this->createLog('2026-10-17T11:59:45+00:00');

        $incident = $this->engine->evaluate($this->logDto());

        $this->assertNull($incident);
        $this->assertDatabaseCount('incidents', 0);
        Event::assertNotDispatched(IncidentTriggered::class);
        Queue::assertNotPushed(AnalyzeIncidentJob::class);
    }

    public function test_it_does_not_create_a_duplicate_incident_for_the_same_rule_and_attacker(): void
    {
        Queue::fake();
        Event::fake();

        $this->createLog('2026-10-17T11:59:30+00:00');
        $this->createLog('2026-10-17T11:59:45+00:00');
        $this->createLog('2026-10-17T12:00:00+00:00');

        $incident = Incident::create([
            'incident_id' => 'inc-20261017-001',
            'title' => 'Existing incident',
            'severity' => 'CRITICAL',
            'status' => 'NEW',
            'target_server' => 'auth-srv-01',
            'attacker_ip' => '1.2.3.4',
            'triggered_rule_id' => 'RULE-SSH-01',
            'log_count_in_window' => 3,
            'first_seen' => '2026-10-17T11:59:30+00:00',
            'last_seen' => '2026-10-17T12:00:00+00:00',
            'logs_summary' => [],
        ]);

        $result = $this->engine->evaluate($this->logDto());

        $this->assertNull($result);
        $this->assertDatabaseCount('incidents', 1);
        $this->assertSame('inc-20261017-001', $incident->incident_id);
        Queue::assertNotPushed(AnalyzeIncidentJob::class);
    }

    public function test_it_ignores_incomplete_logs(): void
    {
        Queue::fake();

        $dto = new NormalizedLogDTO(
            id: (string) Str::uuid(),
            timestamp: '2026-10-17T12:00:00+00:00',
            source_server: 'auth-srv-01',
            log_type: 'auth_log',
            severity: 'MEDIUM',
            source_ip: '',
            destination_port: 22,
            event_type: 'SSH_LOGIN_FAILED',
            raw_message: 'Failed password',
        );

        $this->assertNull($this->engine->evaluate($dto));
        $this->assertDatabaseCount('incidents', 0);
    }

    private function createLog(string $timestamp): void
    {
        Log::create([
            'id' => (string) Str::uuid(),
            'timestamp' => $timestamp,
            'source_server' => 'auth-srv-01',
            'log_type' => 'auth_log',
            'severity' => 'MEDIUM',
            'source_ip' => '1.2.3.4',
            'destination_port' => 22,
            'event_type' => 'SSH_LOGIN_FAILED',
            'raw_message' => 'Failed password for root from 1.2.3.4',
            'metadata' => [],
        ]);
    }

    private function logDto(): NormalizedLogDTO
    {
        return new NormalizedLogDTO(
            id: (string) Str::uuid(),
            timestamp: '2026-10-17T12:00:00+00:00',
            source_server: 'auth-srv-01',
            log_type: 'auth_log',
            severity: 'MEDIUM',
            source_ip: '1.2.3.4',
            destination_port: 22,
            event_type: 'SSH_LOGIN_FAILED',
            raw_message: 'Failed password for root from 1.2.3.4',
            metadata: [],
        );
    }
}
