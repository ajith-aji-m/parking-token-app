<?php

namespace Database\Factories;

use App\Models\RateRule;
use App\Models\VehicleType;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<RateRule> */
class RateRuleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'vehicle_type_id' => VehicleType::factory(),
            'lot_id' => fn (array $a) => VehicleType::find($a['vehicle_type_id'])->lot_id,
            'rule_type' => 'hourly',
            'first_minutes' => 120,
            'first_fee' => 30,
            'per_hour_fee' => 10,
            'daily_cap' => 150,
            'grace_minutes' => 0,
            'valid_from' => now()->subYear(),
        ];
    }
}
