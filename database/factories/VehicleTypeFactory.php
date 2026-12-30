<?php

namespace Database\Factories;

use App\Models\Lot;
use App\Models\VehicleType;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<VehicleType> */
class VehicleTypeFactory extends Factory
{
    public function definition(): array
    {
        return ['lot_id' => Lot::factory(), 'name' => fake()->unique()->word(), 'sort_order' => 0];
    }
}
