<?php

namespace App\Http\Controllers\Admin;

use App\Models\Lot;
use App\Models\User;
use App\Services\AttendantActivityReport;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AttendantActivityController extends AdminController
{
    private const DEFAULT_TIMEZONE = 'Asia/Kolkata';

    public function __invoke(Request $request, AttendantActivityReport $report): Response
    {
        $orgId = $request->user()->organisation_id;

        $data = $request->validate([
            'branch' => ['nullable', 'integer', Rule::exists('lots', 'id')->where('organisation_id', $orgId)],
            'attendant' => ['nullable', 'integer', Rule::exists('users', 'id')->where('organisation_id', $orgId)->where('role', 'attendant')],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ], ['to.after_or_equal' => 'The end date must be on or after the start date.']);

        $lot = isset($data['branch']) ? Lot::find($data['branch'], ['id', 'name', 'timezone']) : null;
        $tz = $lot->timezone ?? self::DEFAULT_TIMEZONE;

        // Dates are whole days in the branch's time zone; the end day is included.
        $toDay = isset($data['to']) ? Carbon::createFromFormat('Y-m-d', $data['to'], $tz) : now($tz);
        $fromDay = isset($data['from']) ? Carbon::createFromFormat('Y-m-d', $data['from'], $tz) : $toDay->copy()->subDays(6);
        if ($fromDay->diffInDays($toDay) > 366) {
            $fromDay = $toDay->copy()->subDays(366);
        }
        $from = $fromDay->copy()->startOfDay();
        $to = $toDay->copy()->addDay()->startOfDay();

        $result = $report->run($orgId, $lot?->id, $data['attendant'] ?? null, $from, $to);

        return Inertia::render('attendants/activity', [
            'rows' => $result['rows'],
            'totals' => $result['totals'],
            'branches' => $this->branchOptions($request),
            'attendantOptions' => User::attendants()->where('organisation_id', $orgId)->orderBy('name')->get(['id', 'name']),
            'filters' => [
                'branch' => $lot?->id,
                'attendant' => $data['attendant'] ?? null,
                'from' => $fromDay->format('Y-m-d'),
                'to' => $toDay->format('Y-m-d'),
            ],
            'timezone' => $tz,
        ]);
    }
}
