<?php

namespace App\Services;

use App\Models\Shift;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AttendantService
{
    public function __construct(private ShiftService $shifts, private AuditLogger $audit, private AttendantAccess $access) {}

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
