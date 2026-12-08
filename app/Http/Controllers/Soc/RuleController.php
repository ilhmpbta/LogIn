<?php

namespace App\Http\Controllers\Soc;

use App\Http\Controllers\Controller;
use App\Models\Rule;
use App\Support\SocPresenter;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class RuleController extends Controller
{
    public function index(): Response
    {
        $rules = Rule::query()
            ->orderBy('rule_id')
            ->get()
            ->map(SocPresenter::rule(...))
            ->all();

        return Inertia::render('rules/Index', [
            'rules' => $rules,
        ]);
    }

    public function toggle(Rule $rule): RedirectResponse
    {
        $rule->update(['is_active' => ! $rule->is_active]);

        return back();
    }
}
