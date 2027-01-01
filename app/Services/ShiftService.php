<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ShiftService
{
    public function __construct(private AuditLogger $audit) {}

    /** Start a shift at the attendant's branch. A repeated start returns the shift that is already open. */
    public function start(User $attendant): Shift
    {
        return DB::transaction(function () use ($attendant) {
            $attendant = User::whereKey($attendant->id)->lockForUpdate()->firstOrFail();
            if (! $attendant->active || ! $attendant->lot_id) {
                throw ValidationException::withMessages(['shift' => "{$attendant->name} is switched off or has no branch."]);
            }

            if ($open = $attendant->openShift()->first()) {
                if ($open->lot_id !== $attendant->lot_id) {
                    throw ValidationException::withMessages(['shift' => "End the shift at {$open->lot->name} first."]);
                }

                return $open;
            }

            $shift = Shift::create(['user_id' => $attendant->id, 'lot_id' => $attendant->lot_id, 'started_at' => now()]);
            $this->audit->log($attendant, 'shift.started', $shift, 'started_at', null, $shift->started_at->toIso8601String());

            return $shift;
        });
    }

    /** End a shift and work out its cash and UPI totals from its payments. An ended shift is left as it is. */
    public function end(Shift $shift, User $by): Shift
    {
        return DB::transaction(function () use ($shift, $by) {
            $shift = Shift::whereKey($shift->id)->lockForUpdate()->firstOrFail();
            if ($shift->ended_at) {
                return $shift;
            }

            $shift->update(['ended_at' => now(), ...$this->totals($shift)]);
            $this->audit->log($by, 'shift.ended', $shift, 'ended_at', null, $shift->ended_at->toIso8601String());

            return $shift;
        });
    }

    /**
     * The attendant's shift at the time of a payment, even if it has ended since (an
     * offline phone syncs late). Otherwise their open shift, as they hold the money now.
     * Locked, so the shift can't be totalled before the payment is saved.
     */
    public function forPayment(User $attendant, int $lotId, Carbon $paidAt): ?Shift
    {
        $shifts = fn () => $attendant->shifts()->where('lot_id', $lotId)->lockForUpdate();

        return $shifts()->where('started_at', '<=', $paidAt)
            ->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>=', $paidAt))
            ->latest('started_at')->first() ?? $shifts()->open()->first();
    }

    /** Total an ended shift again after a payment reached it late, even if it was already checked. */
    public function addLatePayment(Shift $shift, User $by): void
    {
        $old = $shift->cash_expected;
        $shift->fill($this->totals($shift));
        if ($shift->cash_handed_over !== null) {
            $shift->difference = round((float) $shift->cash_handed_over - (float) $shift->cash_expected, 2);
        }
        $shift->save();

        if ($old !== $shift->cash_expected) {
            $this->audit->log($by, 'shift.late_payment', $shift, 'cash_expected', $old, $shift->cash_expected);
        }
    }

    /** End a shift and record its cash in one step, so a shift never ends without its count. */
    public function endWithCash(Shift $shift, User $by, string|float $cash): Shift
    {
        return DB::transaction(fn () => $this->recordCash($this->end($shift, $by), $by, $cash));
    }

    /**
     * What the shift's payments add up to now.
     *
     * @return array{cash_expected: string, upi_total: string}
     */
    public function totals(Shift $shift): array
    {
        $totals = $shift->payments()->toBase()
            ->selectRaw('coalesce(sum(amount) filter (where method = ?), 0)::decimal(10,2) as cash', [PaymentMethod::Cash->value])
            ->selectRaw('coalesce(sum(amount) filter (where method = ?), 0)::decimal(10,2) as upi', [PaymentMethod::Upi->value])
            ->first();

        return ['cash_expected' => $totals->cash, 'upi_total' => $totals->upi];
    }

    /**
     * Record the cash an attendant handed over for an ended shift. The difference is
     * what was handed over minus what was expected, so a shortage is negative. It can
     * be corrected until an admin has checked the shift.
     */
    public function recordCash(Shift $shift, User $by, string|float $cash): Shift
    {
        return DB::transaction(function () use ($shift, $by, $cash) {
            $shift = Shift::whereKey($shift->id)->lockForUpdate()->firstOrFail();
            if (! $shift->ended_at) {
                throw ValidationException::withMessages(['cash_handed_over' => 'End the shift before recording its cash.']);
            }
            if ($shift->checked_at) {
                throw ValidationException::withMessages(['cash_handed_over' => 'This shift has already been checked.']);
            }

            $old = $shift->cash_handed_over;
            $shift->cash_handed_over = $cash;
            if ($old === $shift->cash_handed_over) {
                return $shift;
            }

            $shift->difference = round((float) $shift->cash_handed_over - (float) $shift->cash_expected, 2);
            $shift->save();
            $this->audit->log($by, 'shift.cash_recorded', $shift, 'cash_handed_over', $old, $shift->cash_handed_over);

            return $shift;
        });
    }

    /** An admin counts the cash and signs the shift off. After this its cash can't change. */
    public function check(Shift $shift, User $admin, string|float $cash): Shift
    {
        return DB::transaction(function () use ($shift, $admin, $cash) {
            $shift = $this->recordCash($shift, $admin, $cash);
            $shift->update(['checked_by_user_id' => $admin->id, 'checked_at' => now()]);
            $this->audit->log($admin, 'shift.checked', $shift, 'checked_at', null, $shift->checked_at->toIso8601String());

            return $shift;
        });
    }
}
