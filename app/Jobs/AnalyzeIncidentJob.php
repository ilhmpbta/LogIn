<?php

namespace App\Jobs;

use App\Models\Incident;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class AnalyzeIncidentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 30, 60];

    public function __construct(
        public string $incidentId,
    ) {}

    public function handle(): void
    {
        $incident = Incident::where('incident_id', $this->incidentId)->first();

        if (! $incident) {
            Log::warning('AnalyzeIncidentJob: incident not found', [
                'incident_id' => $this->incidentId,
            ]);

            return;
        }

        $incident->update(['status' => 'ANALYZING']);
    }
}
