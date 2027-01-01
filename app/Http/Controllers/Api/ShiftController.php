<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Shift;
use App\Services\ShiftService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShiftController extends Controller
{
    public function __construct(private ShiftService $shifts) {}

    /** The open shift with what was collected so far, or null. */
    public function show(Request $request): JsonResponse
    {
        $shift = $request->user()->openShift()->first();

        return response()->json(['shift' => $shift ? $this->details($shift) : null]);
    }

    public function start(Request $request): JsonResponse
    {
        $shift = $this->shifts->start($request->user());

        return response()->json(['shift' => $this->details($shift)], $shift->wasRecentlyCreated ? 201 : 200);
    }

    /** End the shift and hand over its cash. Safe to send again with the same cash. */
    public function end(Request $request, int $shift): JsonResponse
    {
        $data = $request->validate(['cash_handed_over' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999']]);
        $shift = $request->user()->shifts()->findOrFail($shift);

        return response()->json(['shift' => $this->details($this->shifts->endWithCash($shift, $request->user(), $data['cash_handed_over']))]);
    }

    /** @return array<string, mixed> */
    private function details(Shift $shift): array
    {
        return [
            ...$shift->only(['id', 'lot_id', 'started_at', 'ended_at', 'cash_handed_over', 'difference', 'checked_at']),
            ...$this->shifts->totals($shift),
        ];
    }
}
