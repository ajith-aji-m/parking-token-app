<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Visit;
use App\Services\VisitService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VisitLookupController extends Controller
{
    /**
     * Find a ticket at the attendant's branch. A plate finds the open ticket. A scanned
     * QR finds its ticket even if it is no longer open, so the phone can say why.
     */
    public function __invoke(Request $request, VisitService $visits): JsonResponse
    {
        $data = $request->validate([
            'plate' => ['required_without:id', 'prohibits:id', 'string', 'max:32'],
            'id' => ['required_without:plate', 'uuid'],
        ]);

        $lot = $request->user()->lot;
        $visit = isset($data['id']) ? $lot->visits()->find($data['id']) : $visits->openTicket($lot, $data['plate']);
        abort_unless($visit !== null, 404, 'No ticket found at this branch.');
        $visit->load(['vehicleType:id,name', 'entryUser:id,name']);

        return response()->json([
            'visit' => $this->details($visit),
            'cost' => $visits->costSoFar($visit),
        ]);
    }

    /** @return array<string, mixed> */
    private function details(Visit $visit): array
    {
        return [
            ...$visit->only(['id', 'lot_id', 'plate', 'token_no', 'vehicle_type_id', 'status', 'entry_at', 'exit_at', 'fee']),
            'vehicle_type' => $visit->vehicleType->name,
            'entry_by' => $visit->entryUser?->name,
        ];
    }
}
