<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PaymentMethod;
use App\Services\PaymentReport;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PaymentController extends AdminController
{
    private const MAX_DAYS = 31;

    /** Payments with daily totals per branch, for the last 7 days unless asked otherwise. */
    public function index(Request $request, PaymentReport $report): Response
    {
        $data = $request->validate([
            'branch' => ['nullable', 'integer'],
            'method' => ['nullable', Rule::enum(PaymentMethod::class)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ], ['to.after_or_equal' => 'The end date must be on or after the start date.']);

        $lots = $this->organisation($request)->lots()->orderBy('name')->get(['id', 'name', 'timezone']);
        $lot = isset($data['branch']) ? $lots->find($data['branch']) ?? abort(404) : null;
        $tz = $lot->timezone ?? self::DEFAULT_TIMEZONE;
        $lotIds = $lot ? collect([$lot->id]) : $lots->pluck('id');

        // Whole days in the branch's time zone; the end day is included.
        $day = fn (string $date) => Carbon::createFromFormat('Y-m-d', $date, $tz)->startOfDay();
        $last = isset($data['to']) ? $day($data['to']) : now($tz)->startOfDay();
        $first = isset($data['from']) ? $day($data['from']) : $last->copy()->subDays(6);
        $first = $first->max($last->copy()->subDays(self::MAX_DAYS - 1));
        $end = $last->copy()->addDay();

        return Inertia::render('payments/index', [
            'payments' => $report->list($lotIds, $first, $end, PaymentMethod::tryFrom($data['method'] ?? '')),
            'days' => $report->totals($lotIds, $first, $end, 'day'),
            'branches' => $lots->map->only(['id', 'name']),
            'filters' => [
                'branch' => $lot?->id,
                'method' => $data['method'] ?? null,
                'from' => $first->format('Y-m-d'),
                'to' => $last->format('Y-m-d'),
            ],
            'maxDays' => self::MAX_DAYS,
        ]);
    }
}
