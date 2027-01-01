<?php

namespace App\Services;

use App\Enums\VisitStatus;
use App\Models\AuditLog;
use App\Models\Lot;
use App\Models\Shift;
use App\Models\User;
use App\Models\VehicleType;
use App\Models\Visit;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Reads the audit log back in plain words. */
class AuditTrail
{
    /** Every action that is written to the log. A test checks that none is missing. */
    public const ACTIONS = [
        'attendant.created' => 'Attendant added',
        'attendant.enabled' => 'Attendant switched on',
        'attendant.disabled' => 'Attendant switched off',
        'attendant.moved' => 'Attendant moved',
        'attendant.pin_reset' => 'PIN reset',
        'branch.created' => 'Branch added',
        'branch.updated' => 'Branch changed',
        'organisation.updated' => 'Business details changed',
        'rate_rule.changed' => 'Rate changed',
        'report.exported' => 'Report downloaded',
        'shift.started' => 'Shift started',
        'shift.ended' => 'Shift ended',
        'shift.cash_recorded' => 'Shift cash recorded',
        'shift.checked' => 'Shift checked',
        'shift.late_payment' => 'Late payment added to a shift',
        'vehicle_type.created' => 'Vehicle type added',
        'vehicle_type.enabled' => 'Vehicle type switched on',
        'vehicle_type.disabled' => 'Vehicle type switched off',
        'vehicle_type.renamed' => 'Vehicle type renamed',
        'vehicle_type.reordered' => 'Vehicle types reordered',
        'visit.plate_corrected' => 'Plate corrected',
        'visit.closed_no_exit' => 'Ticket closed with no charge',
        'visit.cancelled' => 'Ticket cancelled',
        'visit.exit_after_close' => 'Exit arrived after the ticket was closed',
        'visit.fee_mismatch' => 'Phone showed a different fee',
    ];

    private const STATUSES = [
        VisitStatus::Inside->value => 'Inside', VisitStatus::Exited->value => 'Exited',
        VisitStatus::ClosedNoExit->value => 'Closed, no exit', VisitStatus::Cancelled->value => 'Cancelled',
    ];

    private const FIELDS = ['open_ticket_hours' => 'Long-stay limit (hours)', 'upi_id' => 'UPI ID', 'timezone' => 'Time zone', 'active' => 'Open'];

    /** Fields the action's name already explains. */
    private const SILENT = ['started_at', 'ended_at', 'checked_at', 'sort_order'];

    private const MONEY = ['cash_handed_over', 'cash_expected', 'fee'];

    /**
     * Newest first.
     *
     * @param  Carbon|null  $from  included
     * @param  Carbon|null  $to  not included
     */
    public function list(int $organisationId, ?int $userId, ?string $action, ?Carbon $from, ?Carbon $to, int $perPage = 30): LengthAwarePaginator
    {
        $page = AuditLog::where('organisation_id', $organisationId)
            ->when($userId, fn ($q) => $q->where('user_id', $userId))
            ->when($action, fn ($q) => $q->where('action', $action))
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from->copy()->utc()))
            ->when($to, fn ($q) => $q->where('created_at', '<', $to->copy()->utc()))
            ->with('user:id,name')
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate($perPage)->withQueryString();

        $subjects = $this->subjects($page->getCollection());
        $branches = Lot::where('organisation_id', $organisationId)->pluck('name', 'id');

        return $page->through(fn (AuditLog $log) => [
            ...$log->only(['id', 'visit_id', 'reason', 'created_at']),
            'action' => self::ACTIONS[$log->action] ?? $log->action,
            'user' => $log->user?->name,
            'subject' => $subjects[$log->subject_type][$log->subject_id] ?? null,
            'change' => $this->change($log, $branches),
        ]);
    }

    /**
     * What each row is about, with one query per kind of record on the page.
     *
     * @return array<string, Collection<int|string, string>>
     */
    private function subjects(Collection $logs): array
    {
        $ids = $logs->groupBy('subject_type')->map(fn (Collection $g) => $g->pluck('subject_id')->unique());
        $named = [
            'Visit' => fn ($ids) => Visit::whereKey($ids)->pluck('plate', 'id'),
            'User' => fn ($ids) => User::whereKey($ids)->pluck('name', 'id'),
            'Lot' => fn ($ids) => Lot::whereKey($ids)->pluck('name', 'id'),
            'VehicleType' => fn ($ids) => VehicleType::whereKey($ids)->with('lot:id,name')->get(['id', 'name', 'lot_id'])
                ->mapWithKeys(fn (VehicleType $t) => [$t->id => "{$t->name}, {$t->lot->name}"]),
            'Shift' => fn ($ids) => Shift::whereKey($ids)->with(['user:id,name', 'lot:id,name'])->get(['id', 'user_id', 'lot_id'])
                ->mapWithKeys(fn (Shift $s) => [$s->id => "{$s->user->name}, {$s->lot->name}"]),
        ];

        return $ids->intersectByKeys($named)->map(fn (Collection $i, string $type) => $named[$type]($i))->all();
    }

    /** @return array{field: string|null, old: string|null, new: string|null}|null */
    private function change(AuditLog $log, Collection $branches): ?array
    {
        if (! $log->field || in_array($log->field, self::SILENT, true) || ($log->field === 'active' && $log->action !== 'branch.updated')) {
            return null;
        }

        $words = fn (?string $value) => $value === null ? null : match (true) {
            $log->field === 'rate_rule' => $this->rate(json_decode($value, true)),
            $log->field === 'lot_id' => $branches[$value] ?? 'another branch',
            $log->field === 'status' => self::STATUSES[$value] ?? $value,
            $log->field === 'format' => $value === 'pdf' ? 'PDF' : 'Excel',
            in_array($log->field, self::MONEY, true) => $this->rupees($value),
            in_array($log->field, ['active', 'auto_print'], true) => $value ? 'Yes' : 'No',
            default => $value,
        };

        return [
            'field' => $log->action === 'branch.updated' || $log->action === 'organisation.updated' ? self::FIELDS[$log->field] ?? Str::ucfirst(str_replace('_', ' ', $log->field)) : null,
            'old' => $words($log->old_value),
            'new' => $words($log->new_value),
        ];
    }

    /** For example "₹30 for 2 h, then ₹10 an hour, ₹150 a day at most, 10 min free". */
    private function rate(?array $rule): ?string
    {
        if (! $rule) {
            return null;
        }

        $parts = ($rule['rule_type'] ?? null) === 'per_day'
            ? [$this->rupees($rule['day_fee']).' a day']
            : array_filter([
                $this->rupees($rule['first_fee']).' for '.$this->length((int) $rule['first_minutes']),
                'then '.$this->rupees($rule['per_hour_fee']).' an hour',
                isset($rule['daily_cap']) ? $this->rupees($rule['daily_cap']).' a day at most' : null,
            ]);
        if (! empty($rule['grace_minutes'])) {
            $parts[] = $rule['grace_minutes'].' min free';
        }

        return implode(', ', $parts);
    }

    private function length(int $minutes): string
    {
        return $minutes % 60 === 0 ? ($minutes / 60).' h' : "{$minutes} min";
    }

    private function rupees(string|float|int|null $amount): string
    {
        $amount = (float) $amount;

        return '₹'.number_format($amount, floor($amount) === $amount ? 0 : 2);
    }
}
