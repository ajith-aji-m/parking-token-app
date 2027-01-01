<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\GateLoginRequest;
use App\Services\AttendantAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class GateSessionController extends Controller
{
    public function store(GateLoginRequest $request, AttendantAccess $access): JsonResponse
    {
        $data = $request->validated();
        ['token' => $token, 'attendant' => $attendant] = $access->signIn($data['phone'], $data['pin'], $data['device_id'], $request->ip());

        return response()->json([
            'token' => $token,
            'attendant' => $attendant->only(['id', 'name', 'phone', 'lot_id']),
        ], 201);
    }

    public function destroy(Request $request, AttendantAccess $access): Response
    {
        $access->signOut($request->user(), $request->user()->currentAccessToken()->name);

        return response()->noContent();
    }
}
