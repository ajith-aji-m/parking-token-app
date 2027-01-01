<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ShiftService
{
    public function __construct(private AuditLogger $audit) {}

    /** End a shift and work out its cash and UPI totals from its payments. An ended shift is left as it is. */
    public function end(Shift $shift, User $by): Shift
    {
        return DB::transaction(function () use ($shift, $by) {
            $shift = Shift::whereKey($shift->id)->lockForUpdate()->firstOrFail();
            if ($shift->ended_at) {
                return $shift;
            }

            $totals = $shift->payments()->toBase()
                ->selectRaw('coalesce(sum(amount) filter (where method = ?), 0) as cash', [PaymentMethod::Cash->value])
                ->selectRaw('coalesce(sum(amount) filter (where method = ?), 0) as upi', [PaymentMethod::Upi->value])
                ->first();

            $shift->update(['ended_at' => now(), 'cash_expected' => $totals->cash, 'upi_total' => $totals->upi]);
            $this->audit->log($by, 'shift.ended', $shift, 'ended_at', null, $shift->ended_at->toIso8601String());

            return $shift;
        });
    }
}
