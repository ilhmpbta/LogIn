<?php

namespace App\Http\Controllers\Soc;

use App\Http\Controllers\Controller;
use App\Models\Log;
use App\Support\SocPresenter;
use Inertia\Inertia;
use Inertia\Response;

class LogController extends Controller
{
    public function __invoke(): Response
    {
        $logs = Log::query()
            ->orderByDesc('timestamp')
            ->limit(200)
            ->get()
            ->reverse()
            ->values();

        return Inertia::render('logs/Index', [
            'logs' => $logs->map(SocPresenter::log(...))->all(),
        ]);
    }
}
