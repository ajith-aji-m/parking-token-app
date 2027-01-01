<?php

namespace App\Services;

use App\Enums\VisitStatus;
use App\Models\Visit;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** When vehicles come in, and which ones stayed past their branch's long-stay limit. Cancelled entries don't count. */
class StayReport
{
    /**
     * Entries in a time range by hour of the day, in the branch's own time zone.
     *
     * @param  Collection<int, int>  $lotIds
     * @return list<int> 24 counts, from midnight
     */
    public function entriesByHour(Collection $lotIds, Carbon $from, Carbon $to): array
    {
        $hours = $this->entered($lotIds, $from, $to)->toBase()
            ->selectRaw('extract(hour from entry_at at time zone lots.timezone)::int as hour, count(*) as entries')
            ->groupByRaw('1')->pluck('entries', 'hour');

        return array_map(fn (int $hour) => (int) ($hours[$hour] ?? 0), range(0, 23));
    }

    /**
     * Vehicles that came in during the range and stayed past the limit, longest first.
     * For one that is still inside, the stay runs up to now.
     *
     * @param  Collection<int, int>  $lotIds
     */
    public function longStays(Collection $lotIds, Carbon $from, Carbon $to, int $perPage = 10, ?int $page = null): LengthAwarePaginator
    {
        $left = 'coalesce(visits.exit_at, visits.closed_at, ?::timestamptz)';

        return $this->entered($lotIds, $from, $to)
            ->whereRaw("{$left} - visits.entry_at > lots.open_ticket_hours * interval '1 hour'", [now()])
            ->with('vehicleType:id,name')
            ->select(['visits.id', 'visits.plate', 'visits.vehicle_type_id', 'visits.entry_at', 'visits.status', 'visits.fee', 'lots.name as branch', 'lots.timezone', 'lots.open_ticket_hours'])
            ->selectRaw("floor(extract(epoch from {$left} - visits.entry_at) / 60)::int as stayed", [now()])
            ->orderByDesc('stayed')->orderBy('visits.id')
            ->paginate($perPage, pageName: 'stays', page: $page)->withQueryString()
            ->through(fn (Visit $v) => [
                ...$v->only(['id', 'plate', 'entry_at', 'status', 'fee', 'branch', 'timezone', 'open_ticket_hours']),
                'vehicle_type' => $v->vehicleType->name,
                'minutes' => $v->stayed,
            ]);
    }

    private function entered(Collection $lotIds, Carbon $from, Carbon $to)
    {
        return Visit::whereIn('visits.lot_id', $lotIds)
            ->where('visits.entry_at', '>=', $from->copy()->utc())->where('visits.entry_at', '<', $to->copy()->utc())
            ->where('visits.status', '<>', VisitStatus::Cancelled->value)
            ->join('lots', 'lots.id', '=', 'visits.lot_id');
    }
}
