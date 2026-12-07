<?php

namespace App\Events;

use App\DataObjects\NormalizedLogDTO;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class LogIngested implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public bool $afterCommit = true;

    public function __construct(
        public NormalizedLogDTO $log,
    ) {}

    public function broadcastOn(): Channel
    {
        return new Channel('soc-logs');
    }

    public function broadcastAs(): string
    {
        return 'LogIngested';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'log' => $this->log->toArray(),
        ];
    }
}
