<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\ReportRequest;
use App\Models\ReportExport;
use App\Services\PaymentReport;
use App\Services\ReportRange;
use App\Services\StayReport;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends AdminController
{
    /** Money collected per day or month and branch, busiest hours and long stays. */
    public function index(ReportRequest $request, PaymentReport $payments, StayReport $stays): Response
    {
        $data = $request->validated();
        $lots = $this->organisation($request)->lots()->orderBy('name')->get(['id', 'name', 'timezone']);
        $lot = isset($data['branch']) ? $lots->find($data['branch']) ?? abort(404) : null;
        $lotIds = $lot ? collect([$lot->id]) : $lots->pluck('id');
        $range = ReportRange::make($data['by'] ?? 'day', $lot->timezone ?? self::DEFAULT_TIMEZONE, $data['from'] ?? null, $data['to'] ?? null);

        // Closures, so that waiting for an export reloads only the list of exports.
        return Inertia::render('reports/index', [
            'rows' => fn () => $payments->totals($lotIds, $range->first, $range->end, $range->by),
            'hours' => fn () => $stays->entriesByHour($lotIds, $range->first, $range->end),
            'longStays' => fn () => $stays->longStays($lotIds, $range->first, $range->end),
            'periods' => $range->periods(),
            'exports' => fn () => ReportExport::where('user_id', $request->user()->id)->with('lot:id,name')
                ->latest()->limit(5)->get(['id', 'lot_id', 'format', 'by', 'from', 'to', 'status', 'created_at']),
            'branches' => $lots->map->only(['id', 'name']),
            'filters' => ['branch' => $lot?->id, 'by' => $range->by, 'from' => $range->from(), 'to' => $range->to()],
            'limits' => ReportRange::LIMITS,
        ]);
    }
}
