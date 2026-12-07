<?php

namespace App\Pipes\Correlation;

use App\Services\Correlation\CorrelationContext;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class LoadRules
{
    /**
     * @param  Closure(CorrelationContext): CorrelationContext  $next
     */
    public function __invoke(CorrelationContext $context, Closure $next): CorrelationContext
    {
        if (! Schema::hasTable('rules')) {
            return $next($context);
        }

        /** @var list<\stdClass> $rules */
        $rules = DB::table('rules')
            ->where('is_active', true)
            ->where('log_type', $context->payload['log_type'] ?? '')
            ->where('event_type', $context->payload['event_type'] ?? '')
            ->orderBy('id')
            ->get()
            ->all();

        $context->rules = $rules;

        return $next($context);
    }
}
