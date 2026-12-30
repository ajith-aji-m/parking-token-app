<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What each attendant did between two moments: vehicles entered and exited,
 * cash and UPI collected, and time signed in on the gate app.
 *
 * Each figure is one grouped aggregate query for every attendant in the filter,
 * however many attendants there are. The attendant list itself is paginated.
 */
class AttendantActivityReport
{
    /**
     * @param  CarbonInterface  $from  start, inclusive (any time zone; compared as an instant)
     * @param  CarbonInterface  $to  end, exclusive
     * @return array{rows: LengthAwarePaginator, totals: array<string, float|int>}
     */
    public function run(int $organisationId, ?int $lotId, ?int $attendantId, CarbonInterface $from, CarbonInterface $to, int $perPage = 20): array
    {
        $from = $from->copy()->utc();
        $to = $to->copy()->utc();
        $ids = $this->attendants($organisationId, $lotId, $attendantId, $from, $to)->select('users.id');

        $entries = $this->visitCounts('entry_user_id', 'entry_at', $ids, $lotId, $from, $to);
        $exits = $this->visitCounts('exit_user_id', 'exit_at', $ids, $lotId, $from, $to);
        $money = $this->collections($ids, $lotId, $from, $to);
        $minutes = $this->signedInMinutes($ids, $lotId, $from, $to);

        $rows = $this->attendants($organisationId, $lotId, $attendantId, $from, $to)
            ->with('lot:id,name')
            ->orderByDesc('active')->orderBy('name')
            ->paginate($perPage, ['id', 'name', 'phone', 'active', 'lot_id'])
            ->withQueryString()
            ->through(fn (User $u) => [
                ...$u->only(['id', 'name', 'phone', 'active']),
                'branch' => $u->lot?->name,
                'entries' => (int) ($entries[$u->id] ?? 0),
                'exits' => (int) ($exits[$u->id] ?? 0),
                'cash' => (float) ($money[$u->id]->cash ?? 0),
                'upi' => (float) ($money[$u->id]->upi ?? 0),
                'minutes' => (int) round($minutes[$u->id] ?? 0),
            ]);

        return [
            'rows' => $rows,
            'totals' => [
                'entries' => (int) $entries->sum(),
                'exits' => (int) $exits->sum(),
                'cash' => round((float) $money->sum('cash'), 2),
                'upi' => round((float) $money->sum('upi'), 2),
                'minutes' => (int) round($minutes->sum()),
            ],
        ];
    }

    /**
     * Attendants of the organisation. With a branch: those working there now,
     * plus anyone who signed in or handled a vehicle there in the range.
     */
    private function attendants(int $organisationId, ?int $lotId, ?int $attendantId, CarbonInterface $from, CarbonInterface $to): Builder
    {
        return User::attendants()
            ->where('organisation_id', $organisationId)
            ->when($attendantId, fn ($q) => $q->whereKey($attendantId))
            ->when($lotId, fn ($q) => $q->where(fn ($w) => $w
                ->where('lot_id', $lotId)
                ->orWhereExists(fn ($s) => $s->from('attendant_sessions')->whereColumn('attendant_sessions.user_id', 'users.id')
                    ->where('attendant_sessions.lot_id', $lotId)->where('login_at', '<', $to)
                    ->where(fn ($o) => $o->whereNull('logout_at')->orWhere('logout_at', '>', $from)))
                ->orWhereExists(fn ($s) => $s->from('visits')->whereColumn('visits.entry_user_id', 'users.id')
                    ->where('visits.lot_id', $lotId)->where('entry_at', '>=', $from)->where('entry_at', '<', $to))
                ->orWhereExists(fn ($s) => $s->from('visits')->whereColumn('visits.exit_user_id', 'users.id')
                    ->where('visits.lot_id', $lotId)->where('exit_at', '>=', $from)->where('exit_at', '<', $to))));
    }

    /** @return Collection<int, int> count keyed by user id */
    private function visitCounts(string $userColumn, string $timeColumn, Builder $ids, ?int $lotId, CarbonInterface $from, CarbonInterface $to): Collection
    {
        return DB::table('visits')
            ->whereIn($userColumn, $ids)
            ->where($timeColumn, '>=', $from)->where($timeColumn, '<', $to)
            ->when($lotId, fn ($q) => $q->where('lot_id', $lotId))
            ->groupBy($userColumn)
            ->selectRaw("{$userColumn} as user_id, count(*) as total")
            ->pluck('total', 'user_id');
    }

    /** @return Collection<int, object{cash: string, upi: string}> keyed by user id */
    private function collections(Builder $ids, ?int $lotId, CarbonInterface $from, CarbonInterface $to): Collection
    {
        return DB::table('payments')
            ->whereIn('user_id', $ids)
            ->where('paid_at', '>=', $from)->where('paid_at', '<', $to)
            ->when($lotId, fn ($q) => $q->where('lot_id', $lotId))
            ->groupBy('user_id')
            ->selectRaw('user_id, coalesce(sum(amount) filter (where method = ?), 0) as cash, coalesce(sum(amount) filter (where method <> ?), 0) as upi', [PaymentMethod::Cash->value, PaymentMethod::Cash->value])
            ->get()->keyBy('user_id');
    }

    /**
     * Minutes signed in, counting only the part of each session inside the range.
     * A session with no sign-out yet counts up to now.
     *
     * @return Collection<int, float> keyed by user id
     */
    private function signedInMinutes(Builder $ids, ?int $lotId, CarbonInterface $from, CarbonInterface $to): Collection
    {
        $now = now()->utc();

        return DB::table('attendant_sessions')
            ->whereIn('user_id', $ids)
            ->where('login_at', '<', $to)
            ->whereRaw('coalesce(logout_at, ?) > ?', [$now, $from])
            ->when($lotId, fn ($q) => $q->where('lot_id', $lotId))
            ->groupBy('user_id')
            ->selectRaw(
                'user_id, sum(greatest(0, extract(epoch from (least(coalesce(logout_at, ?), ?::timestamptz) - greatest(login_at, ?::timestamptz))))) / 60 as minutes',
                [$now, $to, $from],
            )
            ->pluck('minutes', 'user_id');
    }
}
