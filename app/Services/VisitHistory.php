<?php

namespace App\Services;

use App\Enums\VisitStatus;
use App\Models\Visit;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Past and open visits, newest entry first. */
class VisitHistory
{
    /**
     * @param  Collection<int, int>  $lotIds
     * @param  string|null  $plate  normalised start of a plate
     * @param  Carbon|null  $from  earliest time in, included
     * @param  Carbon|null  $to  latest time in, not included
     */
    public function search(Collection $lotIds, ?string $plate, ?Carbon $from, ?Carbon $to, ?VisitStatus $status, int $perPage = 20): LengthAwarePaginator
    {
        return Visit::whereIn('lot_id', $lotIds)
            ->when($plate, fn ($q) => $q->where('plate', 'like', $plate.'%')) // plates are only A-Z and 0-9
            ->when($from, fn ($q) => $q->where('entry_at', '>=', $from->copy()->utc()))
            ->when($to, fn ($q) => $q->where('entry_at', '<', $to->copy()->utc()))
            ->when($status, fn ($q) => $q->where('status', $status->value))
            ->with(['lot:id,name,timezone', 'vehicleType:id,name'])
            ->orderByDesc('entry_at')->orderByDesc('id')
            ->paginate($perPage, ['id', 'lot_id', 'plate', 'vehicle_type_id', 'token_no', 'entry_at', 'exit_at', 'closed_at', 'minutes', 'fee', 'status'])
            ->withQueryString()
            ->through(fn (Visit $v) => [
                ...$v->only(['id', 'plate', 'token_no', 'entry_at', 'minutes', 'fee', 'status']),
                'left_at' => $v->exit_at ?? $v->closed_at,
                'branch' => $v->lot->name,
                'timezone' => $v->lot->timezone,
                'vehicle_type' => $v->vehicleType->name,
            ]);
    }
}
