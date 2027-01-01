<?php

namespace Tests\Feature\Admin;

use App\Models\RateRule;
use App\Models\VehicleType;

class RateTest extends AdminTestCase
{
    public function test_saving_a_rate_keeps_the_old_rule_and_shows_a_preview(): void
    {
        $car = VehicleType::factory()->create(['lot_id' => $this->lot->id, 'name' => 'Car']);
        $old = RateRule::factory()->create(['vehicle_type_id' => $car->id]);

        $this->actingAs($this->admin)->post("/vehicle-types/{$car->id}/rate", [
            'rule_type' => 'hourly', 'first_minutes' => 60, 'first_fee' => 20, 'per_hour_fee' => 10, 'daily_cap' => 120, 'grace_minutes' => 5,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('rate_rules', ['id' => $old->id]);
        $this->assertSame(2, $car->rateRules()->count());

        $this->travel(1)->seconds();
        $this->actingAs($this->admin)->get("/rates?branch={$this->lot->id}")
            ->assertInertia(fn ($page) => $page->component('rates/index')
                ->where('vehicleTypes.0.current_rate_rule.first_fee', '20.00')
                ->where('vehicleTypes.0.preview.2.fee', 50)); // 3 h 20 min = 20 + 3 x 10
    }

    public function test_per_day_rule_needs_a_day_fee(): void
    {
        $car = VehicleType::factory()->create(['lot_id' => $this->lot->id]);

        $this->actingAs($this->admin)->post("/vehicle-types/{$car->id}/rate", ['rule_type' => 'per_day', 'grace_minutes' => 0])
            ->assertSessionHasErrors('day_fee');
    }

    public function test_admin_can_add_a_vehicle_type(): void
    {
        $this->actingAs($this->admin)->post("/branches/{$this->lot->id}/vehicle-types", ['name' => 'Mini truck'])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('vehicle_types', ['lot_id' => $this->lot->id, 'name' => 'Mini truck']);
    }

    public function test_try_a_stay_shows_the_fee_for_each_switched_on_type(): void
    {
        $car = VehicleType::factory()->create(['lot_id' => $this->lot->id, 'name' => 'Car', 'sort_order' => 0]);
        RateRule::factory()->create(['vehicle_type_id' => $car->id]);
        VehicleType::factory()->create(['lot_id' => $this->lot->id, 'name' => 'Van', 'sort_order' => 1]);
        VehicleType::factory()->create(['lot_id' => $this->lot->id, 'name' => 'Heavy', 'sort_order' => 2, 'active' => false]);

        $this->actingAs($this->admin)->get("/rates?branch={$this->lot->id}&hours=3&minutes=20")
            ->assertInertia(fn ($page) => $page
                ->where('stay.label', '3 h 20 min')
                ->has('stay.fees', 2)
                ->where('stay.fees.0.fee', 50) // 30 + 2 x 10
                ->where('stay.fees.1.name', 'Van')
                ->where('stay.fees.1.fee', null));
    }

    public function test_a_missing_or_bad_stay_is_ignored(): void
    {
        foreach (['', '&hours=-1&minutes=0', '&hours=1&minutes=75', '&hours=abc&minutes=0', '&hours[]=1&minutes=0'] as $query) {
            $this->actingAs($this->admin)->get("/rates?branch={$this->lot->id}{$query}")
                ->assertOk()->assertInertia(fn ($page) => $page->where('stay', null));
        }
    }
}
