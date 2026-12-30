<?php

namespace Database\Factories;

use App\Models\Lot;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'role' => 'admin',
            'active' => true,
            'organisation_id' => Organisation::factory(),
        ];
    }

    /** A gate attendant at the given branch (phone + PIN 1234, no email login). */
    public function attendant(Lot $lot): static
    {
        return $this->state(fn () => [
            'role' => 'attendant',
            'email' => null,
            'password' => null,
            'phone' => '9'.fake()->unique()->numerify('#########'),
            'pin_hash' => Hash::make('1234'),
            'organisation_id' => $lot->organisation_id,
            'lot_id' => $lot->id,
        ]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
