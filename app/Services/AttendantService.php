<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AttendantService
{
    public function __construct(private ShiftService $shifts, private AuditLogger $audit, private AttendantAccess $access) {}

    /** Attendants with their branch and open shift, switched-on ones first. */
    public function list(int $organisationId, ?int $lotId = null, string $search = ''): LengthAwarePaginator
    {
        return User::attendants()
            ->where('organisation_id', $organisationId)
            ->with([
                'lot:id,name',
                'openShift' => fn ($q) => $q->select('id', 'user_id', 'started_at')
                    ->withSum(['payments as cash_so_far' => fn ($p) => $p->where('method', PaymentMethod::Cash->value)], 'amount'),
            ])
            ->when($lotId, fn ($q) => $q->where('lot_id', $lotId))
            ->when($search, fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'ilike', "%{$s}%")->orWhere('phone', 'like', "%{$s}%")))
            ->orderByDesc('active')->orderBy('name')
            ->paginate(20, ['id', 'name', 'phone', 'active', 'lot_id'])->withQueryString();
    }

    public function switchOn(User $attendant, User $by): void
    {
        DB::transaction(fn () => $this->setActive($attendant, $by, true));
    }

    /**
     * Stop an attendant signing in. Refused while they have an open shift, unless
     * the admin ends it too, so its cash is never left uncounted.
     *
     * @return Collection<int, Shift> the shifts that were ended
     */
    public function switchOff(User $attendant, User $by, bool $endShift = false): Collection
    {
        return DB::transaction(function () use ($attendant, $by, $endShift) {
            // Any branch: they may have been moved since the shift started.
            $open = $attendant->shifts()->open()->get();

            if ($open->isNotEmpty() && ! $endShift) {
                throw ValidationException::withMessages([
                    'shift' => "{$attendant->name} has an open shift. End the shift to switch them off.",
                ]);
            }

            $ended = $open->map(fn (Shift $shift) => $this->shifts->end($shift, $by));
            $this->setActive($attendant, $by, false);
            $this->access->signOutEverywhere($attendant);

            return $ended;
        });
    }

    private function setActive(User $attendant, User $by, bool $active): void
    {
        if ($attendant->active === $active) {
            return;
        }

        $attendant->update(['active' => $active]);
        $this->audit->log($by, $active ? 'attendant.enabled' : 'attendant.disabled', $attendant, 'active', ! $active, $active);
    }
}
