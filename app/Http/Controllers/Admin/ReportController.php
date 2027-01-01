<?php

namespace App\Http\Controllers\Admin;

use App\Services\PaymentReport;
use App\Services\StayReport;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends AdminController
{
    /** The longest range for each grouping, in that unit. */
    private const LIMITS = ['day' => 92, 'month' => 24];

    /** Money collected per day or month and branch, busiest hours and long stays. Shows the last 30 days, or 12 months, unless asked otherwise. */
    public function index(Request $request, PaymentReport $payments, StayReport $stays): Response
    {
        $data = $request->validate([
            'branch' => ['nullable', 'integer'],
            'by' => ['nullable', Rule::in(array_keys(self::LIMITS))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ], ['to.after_or_equal' => 'The end date must be on or after the start date.']);

        $lots = $this->organisation($request)->lots()->orderBy('name')->get(['id', 'name', 'timezone']);
        $lot = isset($data['branch']) ? $lots->find($data['branch']) ?? abort(404) : null;
        $lotIds = $lot ? collect([$lot->id]) : $lots->pluck('id');
        $by = $data['by'] ?? 'day';
        [$first, $end] = $this->range($data, $by, $lot->timezone ?? self::DEFAULT_TIMEZONE);

        return Inertia::render('reports/index', [
            'rows' => $payments->totals($lotIds, $first, $end, $by),
            'hours' => $stays->entriesByHour($lotIds, $first, $end),
            'longStays' => $stays->longStays($lotIds, $first, $end),
            'periods' => $this->periods($first, $end, $by),
            'branches' => $lots->map->only(['id', 'name']),
            'filters' => [
                'branch' => $lot?->id,
                'by' => $by,
                'from' => $first->format('Y-m-d'),
                'to' => $end->copy()->subDay()->format('Y-m-d'),
            ],
            'limits' => self::LIMITS,
        ]);
    }

    /**
     * Whole days or whole months in the branch's time zone. The end is not included.
     *
     * @return array{Carbon, Carbon}
     */
    private function range(array $data, string $by, string $timezone): array
    {
        $start = fn (Carbon $date) => $by === 'month' ? $date->startOfMonth() : $date->startOfDay();
        $day = fn (string $date) => $start(Carbon::createFromFormat('Y-m-d', $date, $timezone));

        $last = isset($data['to']) ? $day($data['to']) : $start(now($timezone));
        $first = isset($data['from']) ? $day($data['from']) : $last->copy()->sub($by, $by === 'month' ? 11 : 29);
        // A start without an end can lie in the future.
        $first = $first->min($last)->max($last->copy()->sub($by, self::LIMITS[$by] - 1));

        return [$first, $last->copy()->add($by, 1)];
    }

    /** Every period in the range, so the chart also shows the empty ones. @return list<string> */
    private function periods(Carbon $first, Carbon $end, string $by): array
    {
        $periods = [];
        for ($at = $first->copy(); $at->lt($end); $at->add($by, 1)) {
            $periods[] = $at->format($by === 'month' ? 'Y-m' : 'Y-m-d');
        }

        return $periods;
    }
}
