<?php

namespace App\Services;

use App\Models\Lot;
use App\Models\RateRule;
use App\Models\User;
use App\Models\VehicleType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Rules are never edited in place. A change adds a new rule from now on, so past
 * visits are still priced by the rule that was valid when they came in.
 */
class RateService
{
    private const FIELDS = ['rule_type', 'first_minutes', 'first_fee', 'per_hour_fee', 'daily_cap', 'day_fee', 'grace_minutes'];

    public function __construct(private VehicleTypeService $types, private AuditLogger $audit) {}

    public function change(VehicleType $type, User $by, array $fields): RateRule
    {
        return DB::transaction(function () use ($type, $by, $fields) {
            $old = $type->currentRateRule;
            $rule = RateRule::create([
                ...$fields,
                'lot_id' => $type->lot_id,
                'vehicle_type_id' => $type->id,
                'valid_from' => now(),
                'created_by_user_id' => $by->id,
            ]);
            $this->audit->log($by, 'rate_rule.changed', $type, 'rate_rule', $old?->toArray(), $rule->toArray());

            return $rule;
        });
    }

    /**
     * Copy the current rate of every switched-on type to another branch. Types are
     * matched by name, ignoring case, and added when missing. Types only the target
     * has are left alone, and a rate that is already the same gets no new rule.
     *
     * @return array{changed: int, added: int}
     */
    public function copy(Lot $from, Lot $to, User $by): array
    {
        return DB::transaction(function () use ($from, $to, $by) {
            Lot::whereKey($to->id)->lockForUpdate()->first(); // two copies at once must not add a type twice

            $key = fn (VehicleType $t) => Str::lower($t->name);
            $source = $from->vehicleTypes()->active()->has('currentRateRule')->with('currentRateRule')->get()->keyBy($key);
            if ($source->isEmpty()) {
                throw ValidationException::withMessages(['from' => "{$from->name} has no rates to copy."]);
            }

            $target = $to->vehicleTypes()->with('currentRateRule')->get()->keyBy($key);
            $count = ['changed' => 0, 'added' => 0];

            foreach ($source as $name => $type) {
                $fields = $type->currentRateRule->only(self::FIELDS);
                $match = $target->get($name);

                if ($match?->currentRateRule?->only(self::FIELDS) === $fields) {
                    continue;
                }

                $this->change($match ?? $this->types->create($to, $by, $type->name), $by, $fields);
                $count[$match ? 'changed' : 'added']++;
            }

            return $count;
        });
    }
}
