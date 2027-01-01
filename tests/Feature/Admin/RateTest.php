<?php

namespace Tests\Feature\Admin;

use App\Models\Lot;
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

    public function test_copying_rates_matches_types_by_name_and_keeps_old_rules(): void
    {
        $from = Lot::factory()->create(['organisation_id' => $this->admin->organisation_id]);
        $rate = fn (Lot $lot, string $name, int $fee, bool $active = true) => RateRule::factory()->create([
            'vehicle_type_id' => VehicleType::factory()->create(['lot_id' => $lot->id, 'name' => $name, 'active' => $active])->id,
            'first_fee' => $fee,
        ]);
        $rate($from, 'car', 45);
        $rate($from, 'Bike', 10);
        $rate($from, 'Van', 60);
        $rate($from, 'Bus', 90, active: false);
        $oldCar = $rate($this->lot, 'Car', 30);
        $sameBike = $rate($this->lot, 'Bike', 10);
        $rate($this->lot, 'Auto', 20);

        $this->actingAs($this->admin)->post("/branches/{$this->lot->id}/copy-rates", ['from' => $from->id])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', "Rates copied from {$from->name}: 1 changed, 1 added.");

        $this->travel(1)->seconds();
        $fees = $this->lot->vehicleTypes()->with('currentRateRule')->get()->mapWithKeys(fn ($t) => [$t->name => $t->currentRateRule->first_fee]);
        $this->assertEquals(['Car' => '45.00', 'Bike' => '10.00', 'Auto' => '20.00', 'Van' => '60.00'], $fees->all());
        $this->assertSame('30.00', $oldCar->refresh()->first_fee);
        $this->assertSame(2, $oldCar->vehicleType->rateRules()->count());
        $this->assertSame(1, $sameBike->vehicleType->rateRules()->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'rate_rule.changed', 'subject_id' => $oldCar->vehicle_type_id]);
        $this->assertSame(4, $from->rateRules()->count());

        // Copying again changes nothing.
        $this->actingAs($this->admin)->post("/branches/{$this->lot->id}/copy-rates", ['from' => $from->id]);
        $this->assertSame(5, $this->lot->rateRules()->count());
    }

    public function test_rates_can_only_be_copied_between_the_admins_own_branches(): void
    {
        $foreign = Lot::factory()->create();
        $empty = Lot::factory()->create(['organisation_id' => $this->admin->organisation_id]);
        $this->actingAs($this->admin);

        foreach ([$foreign->id, $this->lot->id, $empty->id, null] as $from) {
            $this->post("/branches/{$this->lot->id}/copy-rates", ['from' => $from])->assertSessionHasErrors('from');
        }
        $this->post("/branches/{$foreign->id}/copy-rates", ['from' => $this->lot->id])->assertNotFound();
    }
}
