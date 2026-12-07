<?php

namespace App\Services\Correlation;

use App\DataObjects\NormalizedLogDTO;
use App\Models\Incident;
use App\Pipes\Correlation\EvaluateThresholdPipe;
use App\Pipes\Correlation\LoadRules;
use App\Pipes\Correlation\TriggerIncidentPipe;
use Illuminate\Support\Facades\Pipeline;

class CorrelationEngine
{
    /**
     * Run an ingested log through the correlation pipeline.
     */
    public function evaluate(NormalizedLogDTO $log): ?Incident
    {
        if ($log->event_type === '' || $log->log_type === '' || $log->source_ip === '') {
            return null;
        }

        $context = new CorrelationContext($log);

        Pipeline::send($context)
            ->through([
                LoadRules::class,
                EvaluateThresholdPipe::class,
                TriggerIncidentPipe::class,
            ])
            ->thenReturn();

        return $context->incident;
    }
}
