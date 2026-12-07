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

        // TODO: ReAct/Prism Analysis
    }
}
