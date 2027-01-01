<?php

namespace App\Services;

use App\Models\Lot;
use App\Models\RateRule;
use App\Models\Visit;

/** What the gate app needs to issue tickets and price exits without a connection. */
class GateConfig
{
    /** @return array{branch: array<string, mixed>, vehicle_types: list<array<string, mixed>>, rate_rules: list<array<string, mixed>>, server_time: string} */
    public function for(Lot $lot): array
    {
        return [
            'branch' => [
                ...$lot->only(['id', 'name', 'address', 'timezone', 'token_prefix', 'open_ticket_hours', 'auto_print', 'upi_id', 'ticket_key']),
                'ticket_url' => url('/t'),
            ],
            'vehicle_types' => $lot->vehicleTypes()->active()->get(['id', 'name', 'sort_order'])->toArray(),
            'rate_rules' => $this->rules($lot),
            // Lets the phone notice that its clock is wrong.
            'server_time' => now()->toIso8601ZuluString(),
        ];
    }

    /**
     * Newest first. Each type's rule in force, plus the older rules its open tickets
     * came in under, because a stay keeps the rate from its time in. That includes
     * types switched off while one of their vehicles is still inside.
     *
     * @return list<array<string, mixed>>
     */
    private function rules(Lot $lot): array
    {
        $oldest = Visit::inside()->where('lot_id', $lot->id)->toBase()
            ->selectRaw('vehicle_type_id, min(entry_at) as entry_at')
            ->groupBy('vehicle_type_id');

        // A rule is no longer needed once a newer one had started before the oldest open ticket.
        return RateRule::query()
            ->join('vehicle_types', 'vehicle_types.id', '=', 'rate_rules.vehicle_type_id')
            ->leftJoinSub($oldest, 'oldest', 'oldest.vehicle_type_id', '=', 'rate_rules.vehicle_type_id')
            ->where('rate_rules.lot_id', $lot->id)
            ->where(fn ($q) => $q->where('vehicle_types.active', true)->orWhereNotNull('oldest.entry_at'))
            ->whereNotExists(fn ($q) => $q->from('rate_rules as newer')
                ->whereColumn('newer.vehicle_type_id', 'rate_rules.vehicle_type_id')
                ->whereColumn('newer.lot_id', 'rate_rules.lot_id')
                ->whereRaw('(newer.valid_from, newer.id) > (rate_rules.valid_from, rate_rules.id)')
                ->whereRaw('newer.valid_from <= least(oldest.entry_at, ?::timestamptz)', [now()]))
            ->orderByDesc('rate_rules.valid_from')->orderByDesc('rate_rules.id')
            ->get(array_map(fn (string $c) => "rate_rules.{$c}", [
                'id', 'vehicle_type_id', 'rule_type', 'first_minutes', 'first_fee', 'per_hour_fee', 'daily_cap', 'day_fee', 'grace_minutes', 'valid_from',
            ]))->toArray();
    }
}
