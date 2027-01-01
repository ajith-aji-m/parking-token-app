<?php

namespace App\Services;

use App\Models\Lot;
use App\Models\Visit;
use Illuminate\Support\Collection;

/** Branches that need attention now: nearly full, or holding vehicles past the long-stay limit. */
class BranchAlerts
{
    /** A branch counts as nearly full from this share of its capacity. */
    public const NEARLY_FULL_PERCENT = 90;

    /**
     * @param  Collection<int, int>  $lotIds
     * @return list<array{id: int, name: string, inside: int, capacity: int|null, nearly_full: bool, full: bool, long_stays: int, open_ticket_hours: int}>
     */
    public function run(Collection $lotIds): array
    {
        // One grouped query for all branches, over open tickets only.
        $counts = Visit::inside()->whereIn('lot_id', $lotIds)
            ->join('lots', 'lots.id', '=', 'visits.lot_id')->toBase()
            ->selectRaw("lot_id, count(*) as inside, count(*) filter (where entry_at < ?::timestamptz - lots.open_ticket_hours * interval '1 hour') as long_stays", [now()])
            ->groupBy('lot_id')->get()->keyBy('lot_id');

        return Lot::whereKey($counts->keys())->orderBy('name')
            ->get(['id', 'name', 'capacity', 'open_ticket_hours'])
            ->map(function (Lot $lot) use ($counts) {
                $inside = (int) $counts[$lot->id]->inside;

                return [
                    ...$lot->only(['id', 'name', 'capacity', 'open_ticket_hours']),
                    'inside' => $inside,
                    'nearly_full' => $lot->capacity !== null && $inside * 100 >= $lot->capacity * self::NEARLY_FULL_PERCENT,
                    'full' => $lot->capacity !== null && $inside >= $lot->capacity,
                    'long_stays' => (int) $counts[$lot->id]->long_stays,
                ];
            })
            ->filter(fn (array $a) => $a['nearly_full'] || $a['long_stays'] > 0)
            ->values()->all();
    }
}
