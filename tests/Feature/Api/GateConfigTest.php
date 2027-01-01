<?php

namespace Tests\Feature\Api;

use App\Models\RateRule;
use App\Models\VehicleType;
use App\Services\VisitService;

class GateConfigTest extends GateTestCase
{
    /** @return list<int> */
    private function ruleIds(): array
    {
        return array_column($this->getJson('/api/config')->assertOk()->json('rate_rules'), 'id');
    }

    public function test_it_returns_the_attendants_branch_types_and_rates(): void
    {
        $this->lot->update(['token_prefix' => 'C', 'upi_id' => 'lot@upi', 'auto_print' => true]);
        $off = VehicleType::factory()->create(['lot_id' => $this->lot->id, 'name' => 'Bus', 'active' => false]);
        RateRule::factory()->create(['vehicle_type_id' => $off->id]);
        RateRule::factory()->create(); // another organisation's

        $this->getJson('/api/config')->assertOk()
            ->assertJsonPath('branch.id', $this->lot->id)
            ->assertJsonPath('branch.token_prefix', 'C')
            ->assertJsonPath('branch.upi_id', 'lot@upi')
            ->assertJsonPath('branch.auto_print', true)
            ->assertJsonCount(1, 'vehicle_types')->assertJsonPath('vehicle_types.0.name', 'Car')
            ->assertJsonCount(1, 'rate_rules')
            ->assertJsonPath('rate_rules.0.vehicle_type_id', $this->car->id)
            ->assertJsonPath('rate_rules.0.first_fee', '30.00')
            ->assertJsonPath('rate_rules.0.rule_type', 'hourly');
    }

    public function test_it_keeps_older_rates_only_while_a_vehicle_inside_needs_them(): void
    {
        $middle = RateRule::factory()->create(['vehicle_type_id' => $this->car->id, 'valid_from' => now()->subDays(3)]);
        $current = RateRule::factory()->create(['vehicle_type_id' => $this->car->id, 'valid_from' => now()->subDay()]);
        $this->assertSame([$current->id], $this->ruleIds());

        $visits = app(VisitService::class);
        $visit = $visits->recordEntry($this->lot, $this->ravi, ['plate' => 'TN01AB1234', 'vehicle_type_id' => $this->car->id, 'entry_at' => now()->subDays(2)]);
        $this->assertSame([$current->id, $middle->id], $this->ruleIds());

        // Still needed if the type is switched off while the car is inside.
        $this->car->update(['active' => false]);
        $this->assertSame([$current->id, $middle->id], $this->ruleIds());

        $visits->cancel($visit, $this->admin, 'test');
        $this->assertSame([], $this->ruleIds());
    }

    public function test_only_a_signed_in_active_attendant_gets_it(): void
    {
        $this->ravi->update(['active' => false]);
        $this->getJson('/api/config')->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/config')->assertUnauthorized();
        $this->get('/api/config')->assertUnauthorized(); // JSON even without the Accept header
    }
}
