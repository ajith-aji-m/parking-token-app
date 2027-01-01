<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Models\User;
use App\Services\BranchAlerts;
use App\Services\TodaySummary;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends AdminController
{
    public function __invoke(Request $request, TodaySummary $today, BranchAlerts $alerts): Response
    {
        $org = $this->organisation($request);
        $lots = $org->lots()->orderBy('name')->get(['id', 'name', 'timezone']);
        $branchId = $request->integer('branch') ?: null;
        $shown = $branchId && $lots->contains('id', $branchId) ? $lots->where('id', $branchId) : $lots;
        $summary = $today->run($shown);

        return Inertia::render('dashboard', [
            'branches' => $lots->map->only(['id', 'name']),
            'branchId' => $branchId,
            ...$summary,
            'stats' => [
                'branches' => $lots->count(),
                'attendants' => User::where('organisation_id', $org->id)->where('role', Role::Attendant->value)->where('active', true)->count(),
                ...$summary['stats'],
            ],
            'alerts' => $alerts->run($shown->pluck('id')),
        ]);
    }
}
