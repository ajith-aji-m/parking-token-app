<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\VisitStatus;
use App\Events\LotActivity;
use App\Models\Lot;
use App\Models\Payment;
use App\Models\RateRule;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Gate logic shared by the mobile sync API (next module) and the demo command.
 * Every write is idempotent on the phone-made UUID so retries are safe.
 */
class VisitService
{
    public function __construct(private FeeCalculator $fees, private AuditLogger $audit, private ShiftService $shifts, private OrganisationCache $cache) {}

    /** Open ticket for the same plate at this lot, if any (forgotten exit). */
    public function openTicket(Lot $lot, string $plate): ?Visit
    {
        return $lot->visits()->inside()->where('plate', $this->normalisePlate($plate))->latest('entry_at')->first();
    }

    public function recordEntry(Lot $lot, User $attendant, array $data): Visit
    {
        return DB::transaction(function () use ($lot, $attendant, $data) {
            if (! empty($data['id']) && $existing = Visit::find($data['id'])) {
                return $existing; // already synced
            }

            $plate = $this->normalisePlate($data['plate']);
            // Times from the phone carry their own offset (e.g. +05:30). Store them as UTC.
            $entryAt = Carbon::parse($data['entry_at'] ?? now())->utc();

            // Locked, so an exit happening at the same moment finishes first.
            $open = $lot->visits()->inside()->where('plate', $plate)->latest('entry_at')->lockForUpdate()->first();
            // An offline phone can send an entry after a later one for the same plate. Then
            // this is the forgotten ticket, not the one that is open.
            $arrivedLate = $open && $open->entry_at->gt($entryAt);
            if ($open && ! $arrivedLate) {
                $this->closeNoExit($open, $attendant, 're-entry');
            }

            $visit = $lot->visits()->create([
                'id' => $data['id'] ?? null,
                'plate' => $plate,
                'plate_raw' => $data['plate_raw'] ?? null,
                'vehicle_type_id' => $data['vehicle_type_id'],
                'token_no' => $this->tokenFor($lot, $entryAt, $data),
                'device_id' => $data['device_id'] ?? null,
                'entry_at' => $entryAt,
                'entry_user_id' => $attendant->id,
                'status' => VisitStatus::Inside,
                'synced_at' => now(),
            ]);

            event(LotActivity::fromVisit($visit, 'entry'));

            if ($arrivedLate) {
                $this->closeNoExit($visit, $attendant, 're-entry');
                $visit->refresh();
            }

            return $visit;
        });
    }

    /**
     * Price the stay, record the payment and let the vehicle out. A ticket that is no
     * longer inside is left as it is, except that `$evenIfClosed` lets a synced exit
     * replace a no-charge close, so the money taken at the gate is not lost.
     *
     * `$collected` is what an offline phone took without knowing of an online payment.
     * It is saved, up to the fee, so the shift's cash is right and the excess shows.
     */
    public function recordExit(Visit $visit, User $attendant, PaymentMethod $method, ?Carbon $exitAt = null, ?string $paymentId = null, bool $evenIfClosed = false, float $collected = 0): Visit
    {
        return DB::transaction(function () use ($visit, $attendant, $method, $exitAt, $paymentId, $evenIfClosed, $collected) {
            $visit = Visit::whereKey($visit->id)->lockForUpdate()->firstOrFail();
            $reopens = $evenIfClosed && $visit->status === VisitStatus::ClosedNoExit;
            if ($visit->status !== VisitStatus::Inside && ! $reopens) {
                return $visit;
            }
            if ($reopens) {
                $this->audit->log($attendant, 'visit.exit_after_close', $visit, 'status', $visit->status->value, VisitStatus::Exited->value, $visit->id, $visit->close_reason);
                $visit->fill(['closed_at' => null, 'closed_by_user_id' => null, 'close_reason' => null]);
            }

            $exitAt = ($exitAt ?? now())->copy()->utc();
            $minutes = $this->minutesInside($visit, $exitAt);
            $rule = $this->ruleFor($visit);
            $fee = $rule ? $this->fees->calculate($rule, $minutes) : 0.0;

            $visit->update([
                'exit_at' => $exitAt,
                'exit_user_id' => $attendant->id,
                'minutes' => $minutes,
                'fee' => $fee,
                'status' => VisitStatus::Exited,
            ]);

            // What the driver already paid from the ticket page isn't taken again.
            $due = max($this->due($visit, $fee), round(min($collected, $fee), 2));
            if ($due > 0) {
                $shift = $this->shifts->forPayment($attendant, $visit->lot_id, $exitAt);
                Payment::create([
                    'id' => $paymentId,
                    'visit_id' => $visit->id,
                    'lot_id' => $visit->lot_id,
                    'shift_id' => $shift?->id,
                    'amount' => $due,
                    'method' => $method,
                    'user_id' => $attendant->id,
                    'paid_at' => $exitAt,
                ]);
                if ($shift?->ended_at) {
                    $this->shifts->addLatePayment($shift, $attendant);
                }
            }

            event(LotActivity::fromVisit($visit, 'exit', $due, $method->value));

            return $visit;
        });
    }

    /** Close a forgotten ticket with no charge. */
    public function closeNoExit(Visit $visit, User $by, string $reason): void
    {
        $this->endWithoutCharge($visit, $by, $reason, VisitStatus::ClosedNoExit, 'visit.closed_no_exit', 'closed');
    }

    /** Cancel an entry that was a mistake. */
    public function cancel(Visit $visit, User $by, string $reason): void
    {
        $this->endWithoutCharge($visit, $by, $reason, VisitStatus::Cancelled, 'visit.cancelled', 'cancelled');
    }

    public function correctPlate(Visit $visit, User $by, string $plate, string $reason): void
    {
        DB::transaction(function () use ($visit, $by, $plate, $reason) {
            $visit = Visit::whereKey($visit->id)->lockForUpdate()->firstOrFail();
            $plate = $this->normalisePlate($plate);
            $old = $visit->plate;

            if ($plate === '' || strlen($plate) > 16) {
                throw ValidationException::withMessages(['plate' => 'Enter a plate of up to 16 letters and numbers.']);
            }
            if ($plate === $old) {
                throw ValidationException::withMessages(['plate' => 'This is already the plate.']);
            }
            if ($visit->status === VisitStatus::Inside && $this->openTicket($visit->lot, $plate)) {
                throw ValidationException::withMessages(['plate' => "{$plate} already has an open ticket at this branch."]);
            }

            $visit->update(['plate' => $plate]);
            $this->audit->log($by, 'visit.plate_corrected', $visit, 'plate', $old, $plate, $visit->id, $reason);
            event(LotActivity::fromVisit($visit, 'corrected'));
        });
    }

    private function endWithoutCharge(Visit $visit, User $by, string $reason, VisitStatus $status, string $action, string $event): void
    {
        DB::transaction(function () use ($visit, $by, $reason, $status, $action, $event) {
            $visit = Visit::whereKey($visit->id)->lockForUpdate()->firstOrFail();
            if ($visit->status !== VisitStatus::Inside) {
                throw ValidationException::withMessages(['reason' => 'This vehicle is no longer inside.']);
            }

            $visit->update(['status' => $status, 'closed_at' => now(), 'closed_by_user_id' => $by->id, 'close_reason' => $reason]);
            $this->audit->log($by, $action, $visit, 'status', VisitStatus::Inside->value, $status->value, $visit->id, $reason);
            event(LotActivity::fromVisit($visit, $event));
        });
    }

    public function ruleFor(Visit $visit): ?RateRule
    {
        return RateRule::where('lot_id', $visit->lot_id)
            ->where('vehicle_type_id', $visit->vehicle_type_id)
            ->where('valid_from', '<=', $visit->entry_at)
            ->orderByDesc('valid_from')->orderByDesc('id')
            ->first();
    }

    /**
     * What an open ticket would cost if the vehicle left now. Nothing is saved.
     *
     * @return array{minutes: int, fee: float|null, paid: float, due: float|null, lines: list<array{label: string, amount: float}>}|null
     */
    public function costSoFar(Visit $visit): ?array
    {
        if ($visit->status !== VisitStatus::Inside) {
            return null;
        }

        $minutes = $this->minutesInside($visit, now());
        $rule = $this->ruleFor($visit);

        $fee = $rule ? $this->fees->calculate($rule, $minutes) : null;

        return [
            'minutes' => $minutes,
            'fee' => $fee,
            'paid' => $this->paid($visit),
            'due' => $fee === null ? null : $this->due($visit, $fee),
            'lines' => $rule ? $this->fees->breakdown($rule, $minutes) : [],
        ];
    }

    /** Everything received for the visit so far. */
    public function paid(Visit $visit): float
    {
        return (float) $visit->payments()->sum('amount');
    }

    private function due(Visit $visit, float $fee): float
    {
        return max(0.0, round($fee - $this->paid($visit), 2));
    }

    public function minutesInside(Visit $visit, Carbon $until): int
    {
        return (int) max(0, $visit->entry_at->diffInMinutes($until));
    }

    /**
     * What each open visit would cost at `$at`, with the rule from its time in, or
     * null when no rate was set. Needs each visit's `lot` with its organisation_id.
     *
     * @param  Collection<int, Visit>  $visits
     * @return array<string, float|null> by visit id
     */
    public function feesSoFar(Collection $visits, Carbon $at): array
    {
        // Same order as ruleFor(): the first rule that had started wins.
        $rules = $visits->pluck('lot.organisation_id')->unique()->mapWithKeys(fn (int $id) => [$id => $this->cache->rateRules($id)]);

        return $visits->mapWithKeys(function (Visit $visit) use ($rules, $at) {
            $rule = $rules[$visit->lot->organisation_id]->get($visit->vehicle_type_id)?->first(fn (RateRule $r) => $r->lot_id === $visit->lot_id && $r->valid_from->lte($visit->entry_at));

            return [$visit->id => $rule ? $this->fees->calculate($rule, $this->minutesInside($visit, $at)) : null];
        })->all();
    }

    public function normalisePlate(string $plate): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $plate));
    }

    /** The phone's token, unless another phone at this branch already used it while offline. */
    private function tokenFor(Lot $lot, Carbon $entryAt, array $data): string
    {
        $token = $data['token_no'] ?? null;
        if (! $token) {
            return $this->nextToken($lot, $entryAt);
        }

        return $lot->visits()->where('token_no', $token)->exists() ? $token.'-'.Str::lower(Str::random(4)) : $token;
    }

    /** Server-made token for entries that arrive without one (phones send their own). */
    private function nextToken(Lot $lot, Carbon $entryAt): string
    {
        $prefix = sprintf('%s-%s-', $lot->token_prefix, $entryAt->format('md'));
        $count = $lot->visits()->where('token_no', 'like', $prefix.'%')->count() + 1;

        return $prefix.sprintf('%04d', $count);
    }
}
