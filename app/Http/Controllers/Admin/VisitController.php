<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\VisitHistoryRequest;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\Visit;
use App\Services\TicketLink;
use App\Services\VehiclesInside;
use App\Services\VisitHistory;
use App\Services\VisitService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class VisitController extends AdminController
{
    private const REASON = ['reason' => ['required', 'string', 'max:200']];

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

    /** Search by the start of a plate, dates, branch and status. */
    public function history(VisitHistoryRequest $request, VisitHistory $history): Response
    {
        $data = $request->validated();
        $lots = $this->organisation($request)->lots()->orderBy('name')->get(['id', 'name', 'timezone']);
        $lot = isset($data['branch']) ? $lots->find($data['branch']) ?? abort(404) : null;
        $tz = $lot->timezone ?? self::DEFAULT_TIMEZONE;
        $result = $history->filter($lot ? collect([$lot->id]) : $lots->pluck('id'), $tz, $data);

        return Inertia::render('visits/history', [
            'visits' => $result['visits'],
            'branches' => $lots->map->only(['id', 'name']),
            'filters' => [
                'plate' => $result['plate'],
                'branch' => $lot?->id,
                'status' => $data['status'] ?? null,
                'from' => $result['from'],
                'to' => $data['to'] ?? null,
            ],
            'recentOnly' => $result['recentOnly'],
            'timezone' => $tz,
        ]);
    }

    /** One visit with its payments and every change made to it. */
    public function show(Request $request, Visit $visit, VisitService $visits, TicketLink $links): Response
    {
        $this->authorizeLot($request, $visit->lot);

        $visit->load([
            'vehicleType:id,name', 'entryUser:id,name', 'exitUser:id,name', 'closedBy:id,name',
            'payments' => fn ($q) => $q->with('user:id,name')->orderBy('paid_at'),
            'auditLogs' => fn ($q) => $q->with('user:id,name')->orderByDesc('id'),
        ]);

        return Inertia::render('visits/show', [
            'visit' => [
                ...$visit->only(['id', 'plate', 'plate_raw', 'token_no', 'entry_at', 'exit_at', 'closed_at', 'close_reason', 'minutes', 'fee', 'status']),
                'vehicle_type' => $visit->vehicleType->name,
                'entry_user' => $visit->entryUser?->name,
                'exit_user' => $visit->exitUser?->name,
                'closed_by' => $visit->closedBy?->name,
            ],
            'branch' => $visit->lot->only(['id', 'name', 'timezone']),
            'ticketUrl' => $links->for($visit),
            'costSoFar' => $visits->costSoFar($visit),
            'payments' => $visit->payments->map(fn (Payment $p) => [
                ...$p->only(['id', 'amount', 'method', 'ref_no', 'paid_at']),
                'user' => $p->user?->name,
            ]),
            'audit' => $visit->auditLogs->map(fn (AuditLog $a) => [
                ...$a->only(['id', 'action', 'field', 'old_value', 'new_value', 'reason', 'created_at']),
                'user' => $a->user?->name,
            ]),
        ]);
    }

    public function correctPlate(Request $request, Visit $visit, VisitService $visits): RedirectResponse
    {
        $this->authorizeLot($request, $visit->lot);
        $data = $request->validate(['plate' => ['required', 'string', 'max:20'], ...self::REASON]);

        $visits->correctPlate($visit, $request->user(), $data['plate'], $data['reason']);

        return back()->with('success', 'Plate corrected.');
    }

    public function close(Request $request, Visit $visit, VisitService $visits): RedirectResponse
    {
        $this->authorizeLot($request, $visit->lot);
        $visits->closeNoExit($visit, $request->user(), $request->validate(self::REASON)['reason']);

        return back()->with('success', 'Visit closed with no charge.');
    }

    public function cancel(Request $request, Visit $visit, VisitService $visits): RedirectResponse
    {
        $this->authorizeLot($request, $visit->lot);
        $visits->cancel($visit, $request->user(), $request->validate(self::REASON)['reason']);

        return back()->with('success', 'Visit cancelled.');
    }
}
