<?php

namespace App\Http\Controllers\Soc;

use App\Http\Controllers\Controller;
use App\Models\Incident;
use App\Models\Log;
use App\Support\SocPresenter;
use Illuminate\Database\Eloquent\Collection;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        /** @var Collection<int, Log> $recentLogs */
        $recentLogs = Log::query()
            ->orderByDesc('timestamp')
            ->limit(200)
            ->get()
            ->reverse()
            ->values();

        /** @var Collection<int, Incident> $recentIncidents */
        $recentIncidents = Incident::query()
            ->orderByDesc('first_seen')
            ->limit(50)
            ->get();

        $oneMinuteAgo = now()->subMinute()->toIso8601String();
        $oneDayAgo = now()->subDay()->toIso8601String();

        return Inertia::render('Dashboard', [
            'logs' => $recentLogs->map(SocPresenter::log(...))->all(),
            'incidents' => $recentIncidents->map(SocPresenter::incident(...))->all(),
            'metrics' => [
                'activeIncidents' => Incident::query()->whereIn('status', ['NEW', 'ANALYZING', 'MITIGATING'])->count(),
                'mitigatedIncidents' => Incident::query()->where('status', 'MITIGATED')->count(),
                'protectedServers' => Log::query()->where('timestamp', '>=', $oneDayAgo)->distinct('source_server')->count('source_server'),
                'logsLastMinute' => Log::query()->where('timestamp', '>=', $oneMinuteAgo)->count(),
            ],
            'generatedAt' => now()->toIso8601String(),
        ]);
    }
}
