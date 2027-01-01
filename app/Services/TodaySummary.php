<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Models\Lot;
use App\Models\Payment;
use App\Models\Visit;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Collection;

/** Today's figures for one or more branches, where today starts at midnight in each branch's time zone. */
class TodaySummary
{
    /**
     * @param  Collection<int, Lot>  $lots  with id and timezone
     * @return array{stats: array{inside: int, todayEntries: int, cash: float, upi: float}, byAttendant: Collection, recent: Collection}
     */
    public function run(Collection $lots): array
    {
        $lotIds = $lots->pluck('id');

        // Each figure is one aggregate query on indexed columns.
        $collected = Payment::query()->tap($this->today($lots, 'payments.lot_id', 'paid_at'))
            ->selectRaw('method, SUM(amount) as total')->groupBy('method')->pluck('total', 'method');

        return [
            'stats' => [
                'inside' => Visit::inside()->whereIn('lot_id', $lotIds)->count(),
                'todayEntries' => Visit::query()->tap($this->today($lots, 'lot_id', 'entry_at'))->count(),
                'cash' => (float) ($collected[PaymentMethod::Cash->value] ?? 0),
                'upi' => (float) ($collected[PaymentMethod::Upi->value] ?? 0) + (float) ($collected[PaymentMethod::Online->value] ?? 0),
            ],
            'byAttendant' => Payment::query()->tap($this->today($lots, 'payments.lot_id', 'paid_at'))
                ->join('users', 'users.id', '=', 'payments.user_id')
                ->selectRaw('users.id, users.name, SUM(payments.amount) as total, COUNT(*) as exits')
                ->groupBy('users.id', 'users.name')->orderByDesc('total')->limit(10)->toBase()->get(),
            'recent' => Visit::whereIn('lot_id', $lotIds)
                ->with(['lot:id,name', 'vehicleType:id,name', 'entryUser:id,name'])
                ->latest('entry_at')->limit(8)
                ->get(['id', 'lot_id', 'plate', 'vehicle_type_id', 'token_no', 'entry_at', 'entry_user_id', 'status', 'fee']),
        ];
    }

    /** Rows of these branches since their own midnight. Branches usually share one time zone, so this is one range. */
    private function today(Collection $lots, string $lotColumn, string $timeColumn): callable
    {
        return fn (Builder $query) => $query->whereIn($lotColumn, $lots->pluck('id'))->where(function (Builder $q) use ($lots, $lotColumn, $timeColumn) {
            foreach ($lots->groupBy('timezone') as $timezone => $group) {
                $q->orWhere(fn (Builder $w) => $w->whereIn($lotColumn, $group->pluck('id'))->where($timeColumn, '>=', now($timezone)->startOfDay()->utc()));
            }
        });
    }
}
