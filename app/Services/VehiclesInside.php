<?php

namespace App\Services;

use App\Models\Visit;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/** Open tickets at one or more branches, longest stay first, priced up to now. */
class VehiclesInside
{
    public function __construct(private VisitService $visits) {}

    /**
     * @param  Collection<int, int>  $lotIds
     * @return array{visits: LengthAwarePaginator, inside: int, longStays: int}
     */
    public function run(Collection $lotIds, int $perPage = 20): array
    {
        $now = now();

        // Each branch has its own long-stay limit.
        $count = Visit::inside()->whereIn('lot_id', $lotIds)
            ->join('lots', 'lots.id', '=', 'visits.lot_id')->toBase()
            ->selectRaw("count(*) as inside, count(*) filter (where entry_at < ?::timestamptz - lots.open_ticket_hours * interval '1 hour') as long_stays", [$now])
            ->first();

        $page = Visit::inside()->whereIn('lot_id', $lotIds)
            ->with(['lot:id,organisation_id,name,timezone,open_ticket_hours', 'vehicleType:id,name', 'entryUser:id,name'])
            ->orderBy('entry_at')->orderBy('id')
            ->paginate($perPage, ['id', 'lot_id', 'plate', 'vehicle_type_id', 'token_no', 'entry_at', 'entry_user_id'], total: $count->inside)
            ->withQueryString();

        $fees = $this->visits->feesSoFar($page->getCollection(), $now);

        $page->through(fn (Visit $v) => [
            ...$v->only(['id', 'plate', 'token_no', 'entry_at']),
            'branch' => $v->lot->name,
            'timezone' => $v->lot->timezone,
            'vehicle_type' => $v->vehicleType->name,
            'attendant' => $v->entryUser?->name,
            'minutes' => $this->visits->minutesInside($v, $now),
            'fee' => $fees[$v->id],
            'long_stay' => $v->entry_at->lt($now->copy()->subHours($v->lot->open_ticket_hours)),
        ]);

        return ['visits' => $page, 'inside' => (int) $count->inside, 'longStays' => (int) $count->long_stays];
    }
}
