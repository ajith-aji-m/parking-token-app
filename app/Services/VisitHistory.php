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
    public function __construct(private VisitService $visits) {}

    /**
     * Search with the filters as typed. Dates are whole days in the given time zone and
     * the end day is included. Without a plate or dates it covers the last 7 days; a
     * plate alone looks through all dates.
     *
     * @param  Collection<int, int>  $lotIds
     * @param  array{plate?: string|null, status?: string|null, from?: string|null, to?: string|null}  $filters
     * @return array{visits: LengthAwarePaginator, plate: string|null, from: string|null, recentOnly: bool}
     */
    public function filter(Collection $lotIds, string $timezone, array $filters): array
    {
        $plate = $this->visits->normalisePlate($filters['plate'] ?? '') ?: null;
        $day = fn (string $date) => Carbon::createFromFormat('Y-m-d', $date, $timezone)->startOfDay();
        $from = isset($filters['from']) ? $day($filters['from']) : null;
        $to = isset($filters['to']) ? $day($filters['to'])->addDay() : null;
        $recentOnly = ! $plate && ! $from && ! $to;
        if (! $plate && ! $from) {
            $from = ($to ?? now($timezone)->startOfDay()->addDay())->copy()->subDays(7);
        }

        return [
            'visits' => $this->search($lotIds, $plate, $from, $to, VisitStatus::tryFrom($filters['status'] ?? '')),
            'plate' => $plate,
            // The start filled in here is shown, so the list never hides a limit.
            'from' => $recentOnly ? null : $from?->format('Y-m-d'),
            'recentOnly' => $recentOnly,
        ];
    }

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
