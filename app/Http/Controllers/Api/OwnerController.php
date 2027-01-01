<?php

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Admin\AdminController;
use App\Http\Requests\VisitHistoryRequest;
use App\Models\Lot;
use App\Models\User;
use App\Services\AttendantService;
use App\Services\BranchAlerts;
use App\Services\OwnerAccess;
use App\Services\TodaySummary;
use App\Services\VehiclesInside;
use App\Services\VisitHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** The app's owner screens. The same services as the admin web pages, as JSON. */
class OwnerController extends AdminController
{
    public function login(Request $request, OwnerAccess $access): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'device_id' => ['required', 'string', 'max:64'],
        ]);
        ['token' => $token, 'owner' => $owner] = $access->signIn($data['email'], $data['password'], $data['device_id'], $request->ip());

        return response()->json([
            'token' => $token,
            'owner' => $owner->only(['id', 'name', 'email', 'organisation_id']),
            'organisation' => $owner->organisation->name,
            'branches' => $owner->organisation->lots()->orderBy('name')->get(['id', 'name', 'timezone', 'active']),
        ], 201);
    }

    public function today(Request $request, TodaySummary $today, BranchAlerts $alerts): JsonResponse
    {
        $lots = $this->lots($request);

        return response()->json([...$today->run($lots), 'alerts' => $alerts->run($lots->pluck('id'))]);
    }

    public function inside(Request $request, VehiclesInside $vehicles): JsonResponse
    {
        return response()->json($vehicles->run($this->lots($request)->pluck('id')));
    }

    public function history(VisitHistoryRequest $request, VisitHistory $history): JsonResponse
    {
        $lots = $this->lots($request);
        $timezone = $request->integer('branch') ? $lots->first()->timezone : self::DEFAULT_TIMEZONE;

        return response()->json($history->filter($lots->pluck('id'), $timezone, $request->validated()));
    }

    public function attendants(Request $request, AttendantService $attendants): JsonResponse
    {
        return response()->json(['attendants' => $attendants->list($request->user()->organisation_id, $request->integer('branch') ?: null)]);
    }

    /** Says which state is wanted instead of flipping it, so sending it twice is safe. */
    public function setAttendantActive(Request $request, User $attendant, AttendantService $attendants): JsonResponse
    {
        abort_unless($attendant->role === Role::Attendant && $attendant->organisation_id === $request->user()->organisation_id, 404);
        $data = $request->validate(['active' => ['required', 'boolean'], 'end_shift' => ['boolean']]);

        $ended = collect();
        if ($request->boolean('active')) {
            $attendants->switchOn($attendant, $request->user());
        } else {
            $ended = $attendants->switchOff($attendant, $request->user(), (bool) ($data['end_shift'] ?? false));
        }

        return response()->json([
            'attendant' => $attendant->only(['id', 'name', 'active']),
            'cash_to_hand_over' => $ended->isNotEmpty() ? number_format((float) $ended->sum('cash_expected'), 2, '.', '') : null,
        ]);
    }

    /** The branch asked for, or all of the organisation's. @return Collection<int, Lot> */
    private function lots(Request $request): Collection
    {
        $branchId = $request->integer('branch') ?: null;
        $lots = $this->organisation($request)->lots()->when($branchId, fn ($q) => $q->whereKey($branchId))->orderBy('name')->get(['id', 'name', 'timezone']);
        abort_if($branchId && $lots->isEmpty(), 404);

        return $lots;
    }
}
