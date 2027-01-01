<?php

namespace Tests\Feature\Api;

use App\Enums\PaymentMethod;
use App\Models\Lot;
use App\Models\User;
use App\Models\VehicleType;
use App\Models\Visit;
use App\Services\VisitService;

class VisitLookupTest extends GateTestCase
{
    private Visit $visit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->visit = app(VisitService::class)->recordEntry($this->lot, $this->ravi, ['plate' => 'TN01AB1234', 'vehicle_type_id' => $this->car->id, 'entry_at' => now()->subHours(3)]);
    }

    public function test_an_open_ticket_is_found_by_plate_or_qr_with_its_cost(): void
    {
        foreach (['plate=tn-01 ab 1234', "id={$this->visit->id}"] as $query) {
            $this->getJson("/api/visits/lookup?{$query}")->assertOk()
                ->assertJsonPath('visit.id', $this->visit->id)
                ->assertJsonPath('visit.status', 'inside')
                ->assertJsonPath('visit.vehicle_type', 'Car')
                ->assertJsonPath('visit.entry_by', 'Ravi')
                ->assertJsonPath('cost.minutes', 180)
                ->assertJsonPath('cost.fee', 40);
        }
    }

    public function test_it_shows_what_was_paid_online_and_what_is_left(): void
    {
        $this->visit->payments()->create(['lot_id' => $this->lot->id, 'amount' => 40, 'method' => 'online', 'gateway_ref' => 'pay_1', 'paid_at' => now()]);
        $url = "/api/visits/lookup?id={$this->visit->id}";

        $this->getJson($url)->assertOk()->assertJsonPath('cost.paid', 40)->assertJsonPath('cost.due', 0);
        $this->travel(61)->minutes(); // two more hours have started
        $this->getJson($url)->assertJsonPath('cost.fee', 60)->assertJsonPath('cost.due', 20);
    }

    public function test_a_used_ticket_is_found_by_qr_but_not_by_plate(): void
    {
        app(VisitService::class)->recordExit($this->visit, $this->ravi, PaymentMethod::Cash);

        $this->getJson("/api/visits/lookup?id={$this->visit->id}")->assertOk()
            ->assertJsonPath('visit.status', 'exited')->assertJsonPath('visit.fee', '40.00')->assertJsonPath('cost', null);
        $this->getJson('/api/visits/lookup?plate=TN01AB1234')->assertNotFound();
    }

    public function test_other_branches_and_bad_searches_find_nothing(): void
    {
        $second = Lot::factory()->create(['organisation_id' => $this->admin->organisation_id]);
        $type = VehicleType::factory()->create(['lot_id' => $second->id]);
        $there = app(VisitService::class)->recordEntry($second, User::factory()->attendant($second)->create(), ['plate' => 'TN02', 'vehicle_type_id' => $type->id]);

        $this->getJson("/api/visits/lookup?id={$there->id}")->assertNotFound();
        $this->getJson('/api/visits/lookup?plate=TN02')->assertNotFound();
        $this->getJson('/api/visits/lookup')->assertUnprocessable();
        $this->getJson('/api/visits/lookup?id=12')->assertUnprocessable();
    }
}
