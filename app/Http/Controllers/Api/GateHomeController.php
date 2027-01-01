<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\GateHome;
use App\Services\VehiclesInside;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What the gate shows between vehicles. Only the attendant's own branch. */
class GateHomeController extends Controller
{
    public function home(Request $request, GateHome $home): JsonResponse
    {
        return response()->json($home->for($request->user()->lot));
    }

    public function inside(Request $request, VehiclesInside $vehicles): JsonResponse
    {
        $search = $request->validate(['search' => ['nullable', 'string', 'max:32']])['search'] ?? null;

        return response()->json(['visits' => $vehicles->run(collect([$request->user()->lot_id]), search: $search)['visits']->items()]);
    }
}
