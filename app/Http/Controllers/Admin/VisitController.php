<?php

namespace App\Http\Controllers\Admin;

use App\Enums\VisitStatus;
use App\Services\VehiclesInside;
use App\Services\VisitHistory;
use App\Services\VisitService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class VisitController extends AdminController
{
    /** Vehicles inside now, at one branch or all of them. */
    public function inside(Request $request, VehiclesInside $vehicles): Response
    {
        $branches = $this->branchOptions($request);
        $lotIds = collect($branches)->pluck('id');
        $branchId = $request->integer('branch') ?: null;
        abort_if($branchId && ! $lotIds->contains($branchId), 404);

        $result = $vehicles->run($branchId ? collect([$branchId]) : $lotIds);

        return Inertia::render('visits/inside', [
            'branches' => $branches,
            'branchId' => $branchId,
            'visits' => $result['visits'],
            'stats' => ['inside' => $result['inside'], 'longStays' => $result['longStays']],
        ]);
    }

    /**
     * Search by the start of a plate, dates, branch and status. Without a plate or
     * dates it shows the last 7 days; a plate alone looks through all dates.
     */
    public function history(Request $request, VisitHistory $history, VisitService $visits): Response
    {
        $data = $request->validate([
            'plate' => ['nullable', 'string', 'max:20'],
            'branch' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::enum(VisitStatus::class)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ], ['to.after_or_equal' => 'The end date must be on or after the start date.']);

        $lots = $this->organisation($request)->lots()->orderBy('name')->get(['id', 'name', 'timezone']);
        $lot = isset($data['branch']) ? $lots->find($data['branch']) ?? abort(404) : null;
        $tz = $lot->timezone ?? self::DEFAULT_TIMEZONE;
        $plate = $visits->normalisePlate($data['plate'] ?? '') ?: null;

        // Dates are whole days in the branch's time zone; the end day is included.
        $from = isset($data['from']) ? Carbon::createFromFormat('Y-m-d', $data['from'], $tz)->startOfDay() : null;
        $to = isset($data['to']) ? Carbon::createFromFormat('Y-m-d', $data['to'], $tz)->startOfDay()->addDay() : null;
        $recentOnly = ! $plate && ! $from && ! $to;
        if (! $plate && ! $from) {
            $from = ($to ?? now($tz)->startOfDay()->addDay())->copy()->subDays(7);
        }

        return Inertia::render('visits/history', [
            'visits' => $history->search($lot ? collect([$lot->id]) : $lots->pluck('id'), $plate, $from, $to, VisitStatus::tryFrom($data['status'] ?? '')),
            'branches' => $lots->map->only(['id', 'name']),
            'filters' => [
                'plate' => $plate,
                'branch' => $lot?->id,
                'status' => $data['status'] ?? null,
                // The start the server filled in is shown, so the list never hides a limit.
                'from' => $recentOnly ? null : $from?->format('Y-m-d'),
                'to' => $data['to'] ?? null,
            ],
            'recentOnly' => $recentOnly,
            'timezone' => $tz,
        ]);
    }
}
