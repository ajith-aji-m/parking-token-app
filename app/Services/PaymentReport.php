<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Models\Payment;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class PaymentReport
{
    /**
     * Payments in a time range, newest first.
     *
     * @param  Collection<int, int>  $lotIds
     */
    public function list(Collection $lotIds, Carbon $from, Carbon $to, ?PaymentMethod $method, int $perPage = 20): LengthAwarePaginator
    {
        return Payment::whereIn('lot_id', $lotIds)
            ->where('paid_at', '>=', $from->copy()->utc())->where('paid_at', '<', $to->copy()->utc())
            ->when($method, fn ($q) => $q->where('method', $method->value))
            ->with(['visit:id,plate', 'lot:id,name,timezone', 'user:id,name'])
            ->orderByDesc('paid_at')->orderByDesc('id')
            ->paginate($perPage, ['id', 'visit_id', 'lot_id', 'user_id', 'amount', 'method', 'ref_no', 'paid_at'])
            ->withQueryString()
            ->through(fn (Payment $p) => [
                ...$p->only(['id', 'visit_id', 'amount', 'method', 'ref_no', 'paid_at']),
                'plate' => $p->visit->plate,
                'branch' => $p->lot->name,
                'timezone' => $p->lot->timezone,
                'attendant' => $p->user?->name,
            ]);
    }

    /**
     * One row per day (2027-01-31) or month (2027-01) and branch, newest first, in the
     * branch's own time zone.
     *
     * @param  Collection<int, int>  $lotIds
     * @param  'day'|'month'  $by
     */
    public function totals(Collection $lotIds, Carbon $from, Carbon $to, string $by): Collection
    {
        return Payment::whereIn('payments.lot_id', $lotIds)
            ->where('paid_at', '>=', $from->copy()->utc())->where('paid_at', '<', $to->copy()->utc())
            ->join('lots', 'lots.id', '=', 'payments.lot_id')->toBase()
            ->selectRaw('to_char(paid_at at time zone lots.timezone, ?) as period, lots.id as branch_id, lots.name as branch, count(*) as payments', [$by === 'month' ? 'YYYY-MM' : 'YYYY-MM-DD'])
            ->selectRaw('coalesce(sum(amount) filter (where method = ?), 0) as cash', [PaymentMethod::Cash->value])
            ->selectRaw('coalesce(sum(amount) filter (where method <> ?), 0) as upi', [PaymentMethod::Cash->value])
            ->selectRaw('sum(amount) as total')
            ->groupByRaw('1, 2, 3')->orderByRaw('1 desc, 3')
            ->get();
    }
}
