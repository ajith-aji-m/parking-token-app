<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\VisitStatus;
use App\Models\Lot;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Applies what a phone recorded, in the order it happened. Every row gets its own result:
 *
 * - applied: saved now
 * - duplicate: already saved by an earlier sync; the phone can drop it
 * - retry: can't be saved yet; send it again later
 * - rejected: will never be accepted; show it to the attendant
 */
class GateSync
{
    public const MAX_ROWS = 200;

    /** How far a phone's clock may run ahead, or an exit may seem to come before its entry. */
    private const CLOCK_SLACK_MINUTES = 5;

    /** ISO 8601 with a zone, with or without milliseconds. */
    private const TIME = 'date_format:Y-m-d\TH:i:sP,Y-m-d\TH:i:sp,Y-m-d\TH:i:s.vP,Y-m-d\TH:i:s.vp';

    public function __construct(private VisitService $visits, private AttendantAccess $access, private AuditLogger $audit) {}

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public function run(User $attendant, string $deviceId, array $rows): array
    {
        return array_map(function (array $row) use ($attendant, $deviceId) {
            $result = $this->apply($attendant, $deviceId, $row);

            return ['type' => $row['type'] ?? null, 'id' => $row['id'] ?? null, ...$result];
        }, $rows);
    }

    /** @return array<string, mixed> */
    private function apply(User $attendant, string $deviceId, array $row): array
    {
        $validator = Validator::make($row, $this->rules($row['type'] ?? null));
        if ($validator->fails()) {
            return $this->refused('invalid', $validator->errors()->first());
        }

        $row = $validator->validated();
        $at = Carbon::parse($row['at'])->utc();
        if ($at->gt(now()->addMinutes(self::CLOCK_SLACK_MINUTES))) {
            return $this->later('clock_ahead', "The time is in the future. Check the phone's clock.");
        }

        try {
            return DB::transaction(fn () => $row['type'] === 'entry'
                ? $this->entry($attendant, $deviceId, $row, $at)
                : $this->exit($attendant, $row, $at));
        } catch (UniqueConstraintViolationException) {
            // The same row, or its token, was being saved by another request at this moment.
            return $this->later('busy', 'Another phone was saving at the same moment.');
        }
    }

    /** @return array<string, mixed> */
    private function rules(mixed $type): array
    {
        return [
            'type' => ['required', Rule::in(['entry', 'exit'])],
            'id' => ['required', 'uuid'], // the visit
            'at' => ['required', 'string', self::TIME],
            ...($type === 'exit' ? [
                'payment_id' => ['required', 'uuid'],
                'method' => ['required', Rule::in([PaymentMethod::Cash->value, PaymentMethod::Upi->value])],
                'fee' => ['required', 'numeric', 'min:0', 'max:99999999'],
                'collected' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            ] : [
                'lot_id' => ['required', 'integer'],
                'plate' => ['required', 'string', 'max:32'],
                'plate_raw' => ['nullable', 'string', 'max:32'],
                'vehicle_type_id' => ['required', 'integer'],
                'token_no' => ['required', 'string', 'max:16'],
            ]),
        ];
    }

    /** @return array<string, mixed> */
    private function entry(User $attendant, string $deviceId, array $row, Carbon $at): array
    {
        $lot = Lot::where('organisation_id', $attendant->organisation_id)->find($row['lot_id']);
        if (! $lot || ! $this->access->workedAt($attendant, $lot->id, $at)) {
            return $this->refused('wrong_branch', 'You were not working at this branch.');
        }

        if ($existing = Visit::find($row['id'])) {
            return $existing->lot_id === $lot->id
                ? ['status' => 'duplicate', ...$this->summary($existing)]
                : $this->refused('conflict', 'This ticket id is already used.');
        }

        $plate = $this->visits->normalisePlate($row['plate']);
        if ($plate === '' || strlen($plate) > 16) {
            return $this->refused('invalid', 'Enter a plate of up to 16 letters and numbers.');
        }
        // A switched-off type is fine: the phone may not have known yet.
        if (! $lot->vehicleTypes()->whereKey($row['vehicle_type_id'])->exists()) {
            return $this->refused('invalid', 'This vehicle type is not at this branch.');
        }

        $visit = $this->visits->recordEntry($lot, $attendant, [
            ...collect($row)->only(['id', 'plate', 'plate_raw', 'vehicle_type_id', 'token_no'])->all(),
            'entry_at' => $at,
            'device_id' => $deviceId,
        ]);

        return ['status' => 'applied', ...$this->summary($visit)];
    }

    /** @return array<string, mixed> */
    private function exit(User $attendant, array $row, Carbon $at): array
    {
        // Locked, so two phones letting the same vehicle out are handled one after the other.
        $visit = Visit::whereKey($row['id'])->lockForUpdate()->first();
        if (! $visit || $visit->lot->organisation_id !== $attendant->organisation_id || ! $this->access->workedAt($attendant, $visit->lot_id, $at)) {
            // Its entry may still be waiting on another offline phone.
            return $this->later('unknown_visit', 'This ticket has not reached the server yet.');
        }

        if ($visit->status === VisitStatus::Exited) {
            $same = $visit->payments()->whereKey($row['payment_id'])->exists()
                || ($visit->exit_user_id === $attendant->id && abs($visit->exit_at->diffInSeconds($at)) <= 1);

            return $same
                ? ['status' => 'duplicate', ...$this->summary($visit)]
                : [...$this->refused('already_exited', 'Another exit was already recorded for this ticket.'), ...$this->summary($visit)];
        }
        if ($visit->status === VisitStatus::Cancelled) {
            return [...$this->refused('cancelled', 'An admin cancelled this ticket.'), ...$this->summary($visit)];
        }
        if ($at->lt($visit->entry_at->copy()->subMinutes(self::CLOCK_SLACK_MINUTES))) {
            return $this->refused('invalid', 'The exit is before the entry.');
        }

        $visit = $this->visits->recordExit($visit, $attendant, PaymentMethod::from($row['method']), $at, $row['payment_id'], evenIfClosed: true, collected: (float) ($row['collected'] ?? 0));

        $mismatch = abs((float) $visit->fee - (float) $row['fee']) >= 0.01;
        if ($mismatch) {
            $this->audit->log($attendant, 'visit.fee_mismatch', $visit, 'fee', number_format((float) $row['fee'], 2, '.', ''), $visit->fee, $visit->id);
        }

        return [
            'status' => 'applied', ...$this->summary($visit), 'fee_mismatch' => $mismatch,
            'overpaid' => max(0.0, round($this->visits->paid($visit) - (float) $visit->fee, 2)),
        ];
    }

    /** What the phone needs to bring its own copy in line with the server. */
    private function summary(Visit $visit): array
    {
        return ['visit' => [
            'status' => $visit->status->value,
            'token_no' => $visit->token_no,
            'plate' => $visit->plate,
            'fee' => $visit->fee,
        ]];
    }

    private function refused(string $code, string $message): array
    {
        return ['status' => 'rejected', 'code' => $code, 'message' => $message];
    }

    private function later(string $code, string $message): array
    {
        return ['status' => 'retry', 'code' => $code, 'message' => $message];
    }
}
