<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\GateSync;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SyncController extends Controller
{
    /** Each row is checked on its own, so one bad row never holds back the rest. */
    public function __invoke(Request $request, GateSync $sync): JsonResponse
    {
        $rows = $request->validate([
            'rows' => ['required', 'list', 'max:'.GateSync::MAX_ROWS],
            'rows.*' => ['array'],
        ])['rows'];

        return response()->json([
            'results' => $sync->run($request->user(), $request->user()->currentAccessToken()->name, $rows),
        ]);
    }
}
