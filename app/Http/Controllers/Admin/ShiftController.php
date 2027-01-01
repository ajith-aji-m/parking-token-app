<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PaymentMethod;
use App\Models\Shift;
use App\Services\ShiftService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class ShiftController extends AdminController
{
    /** Shift cash check: every shift by branch and the day it started, newest first. */
    public function index(Request $request): Response
    {
        $data = $request->validate([
            'branch' => ['nullable', 'integer'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $lots = $this->organisation($request)->lots()->orderBy('name')->get(['id', 'name', 'timezone']);
        $lot = isset($data['branch']) ? $lots->find($data['branch']) ?? abort(404) : null;
        $tz = $lot->timezone ?? self::DEFAULT_TIMEZONE;
        $day = isset($data['date']) ? Carbon::createFromFormat('Y-m-d', $data['date'], $tz)->startOfDay() : null;

        $sum = fn (PaymentMethod $method) => fn ($q) => $q->where('method', $method->value);
        $shifts = Shift::whereIn('lot_id', $lot ? [$lot->id] : $lots->pluck('id'))
            ->when($day, fn ($q) => $q->where('started_at', '>=', $day->copy()->utc())->where('started_at', '<', $day->copy()->addDay()->utc()))
            ->select(['id', 'user_id', 'lot_id', 'started_at', 'ended_at', 'cash_expected', 'cash_handed_over', 'upi_total', 'difference', 'checked_by_user_id', 'checked_at'])
            ->with(['user:id,name', 'lot:id,name,timezone', 'checkedBy:id,name'])
            // An open shift has no totals yet, so its payments so far are shown.
            ->withSum(['payments as cash_so_far' => $sum(PaymentMethod::Cash)], 'amount')
            ->withSum(['payments as upi_so_far' => $sum(PaymentMethod::Upi)], 'amount')
            ->orderByDesc('started_at')->orderByDesc('id')
            ->paginate(20)->withQueryString()
            ->through(fn (Shift $s) => [
                ...$s->only(['id', 'started_at', 'ended_at', 'cash_handed_over', 'difference', 'checked_at']),
                'cash' => $s->ended_at ? $s->cash_expected : ($s->cash_so_far ?? '0.00'),
                'upi' => $s->ended_at ? $s->upi_total : ($s->upi_so_far ?? '0.00'),
                'attendant' => $s->user->name,
                'branch' => $s->lot->name,
                'timezone' => $s->lot->timezone,
                'checked_by' => $s->checkedBy?->name,
            ]);

        return Inertia::render('shifts/index', [
            'shifts' => $shifts,
            'branches' => $lots->map->only(['id', 'name']),
            'filters' => ['branch' => $lot?->id, 'date' => $data['date'] ?? null],
        ]);
    }

    public function check(Request $request, Shift $shift, ShiftService $shifts): RedirectResponse
    {
        $this->authorizeLot($request, $shift->lot);
        $data = $request->validate([
            'cash_handed_over' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999'],
        ]);

        $shifts->check($shift, $request->user(), $data['cash_handed_over']);

        return back()->with('success', "{$shift->user->name}'s shift is checked.");
    }
}
