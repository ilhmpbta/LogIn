<?php

namespace Tests\Unit\LogIngestion;

use App\DataObjects\NormalizedLogDTO;
use App\Events\LogIngested;
use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use PHPUnit\Framework\TestCase;

class LogIngestedTest extends TestCase
{
    public function test_it_broadcasts_after_commit_with_the_expected_payload(): void
    {
        $log = $this->log();
        $event = new LogIngested($log);

        $this->assertInstanceOf(ShouldBroadcast::class, $event);
        $this->assertTrue($event->afterCommit);
        $this->assertSame('LogIngested', $event->broadcastAs());
        $this->assertStringStartsNotWith('.', $event->broadcastAs());
        $this->assertInstanceOf(Channel::class, $event->broadcastOn());
        $this->assertSame('soc-logs', $event->broadcastOn()->name);
        $this->assertSame(['log' => $log->toArray()], $event->broadcastWith());
    }

    private function log(): NormalizedLogDTO
    {
        return new NormalizedLogDTO(
            id: '0192a8b6-5d5b-7d8b-9f32-6b3ac6f4d10b',
            timestamp: '2026-10-17T12:00:00+00:00',
            source_server: 'auth-srv-01',
            log_type: 'auth_log',
            severity: 'HIGH',
            source_ip: '203.0.113.10',
            destination_port: 22,
            event_type: 'SSH_LOGIN_FAILED',
            raw_message: 'Failed password',
            metadata: [],
        );
    }
}
