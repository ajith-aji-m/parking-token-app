<?php

namespace App\Services;

use App\Models\Lot;
use App\Models\Visit;
use Illuminate\Support\Collection;

/** The gate's first screen: how full the branch is and the last vehicles in and out. */
class GateHome
{
    private const RECENT = 4;

    /** @return array{capacity: int|null, inside: int, long_stays: int, open_ticket_hours: int, recent: Collection<int, array<string, mixed>>} */
    public function for(Lot $lot): array
    {
        $count = $lot->visits()->inside()->toBase()
            ->selectRaw('count(*) as inside, count(*) filter (where entry_at < ?) as long_stays', [now()->subHours($lot->open_ticket_hours)])
            ->first();

        return [
            ...$lot->only(['capacity', 'open_ticket_hours']),
            'inside' => (int) $count->inside,
            'long_stays' => (int) $count->long_stays,
            'recent' => $this->last($lot, 'entry_at')->concat($this->last($lot, 'exit_at'))->sortByDesc('at')->take(self::RECENT)->values(),
        ];
    }

    /** @return Collection<int, array<string, mixed>> */
    private function last(Lot $lot, string $time): Collection
    {
        return $lot->visits()->whereNotNull($time)->latest($time)->limit(self::RECENT)
            ->with('vehicleType:id,name')
            ->get(['id', 'plate', 'token_no', 'vehicle_type_id', 'fee', $time])
            ->toBase()
            ->map(fn (Visit $v) => [
                ...$v->only(['id', 'plate', 'token_no']),
                'kind' => $time === 'entry_at' ? 'in' : 'out',
                'vehicle_type' => $v->vehicleType->name,
                'fee' => $time === 'entry_at' ? null : $v->fee,
                'at' => $v->{$time},
            ]);
    }
}
