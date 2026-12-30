<?php

namespace Database\Factories;

use App\Models\Lot;
use App\Models\Organisation;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Lot> */
class LotFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organisation_id' => Organisation::factory(),
            'name' => fake()->unique()->streetName().' Lot',
            'address' => fake()->address(),
            'capacity' => 120,
            'token_prefix' => 'A',
            'open_ticket_hours' => 12,
        ];
    }
}
