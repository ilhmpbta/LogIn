<?php

namespace App\Jobs;

use App\DataObjects\NormalizedLogDTO;
use App\Services\Correlation\CorrelationEngine;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class CorrelationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 30, 60];

    public function __construct(
        public NormalizedLogDTO $log,
    ) {}

    public function handle(CorrelationEngine $engine): void
    {
        $engine->evaluate($this->log);
    }
}
