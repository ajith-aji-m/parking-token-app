<?php

namespace Tests\Feature\Api;

use App\Enums\PaymentMethod;
use App\Models\Lot;
use App\Models\User;
use App\Models\VehicleType;
use App\Models\Visit;
use App\Services\VisitService;
use Illuminate\Support\Facades\DB;

class GateHomeTest extends GateTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->lot->update(['capacity' => 10, 'open_ticket_hours' => 5]);
    }

    private function enter(string $plate, int $minutesAgo, ?string $token = null): Visit
    {
        return app(VisitService::class)->recordEntry($this->lot, $this->ravi, ['plate' => $plate, 'vehicle_type_id' => $this->car->id, 'entry_at' => now()->subMinutes($minutesAgo), 'token_no' => $token]);
    }

    private function enterElsewhere(): void
    {
        $second = Lot::factory()->create(['organisation_id' => $this->admin->organisation_id]);
        $type = VehicleType::factory()->create(['lot_id' => $second->id]);
        app(VisitService::class)->recordEntry($second, User::factory()->attendant($second)->create(), ['plate' => 'TN99ZZ9999', 'vehicle_type_id' => $type->id]);
    }

    public function test_home_shows_how_full_the_branch_is_and_the_last_vehicles(): void
    {
        $this->enterElsewhere();
        $this->enter('TN01AA0001', 400);
        $left = $this->enter('TN01AA0002', 180);
        $this->enter('TN01AA0003', 20);
        app(VisitService::class)->recordExit($left, $this->ravi, PaymentMethod::Cash);

        DB::enableQueryLog();
        $this->getJson('/api/home')->assertOk()
            ->assertJsonPath('capacity', 10)->assertJsonPath('inside', 2)->assertJsonPath('long_stays', 1)
            ->assertJsonCount(4, 'recent')
            ->assertJsonPath('recent.0.plate', 'TN01AA0002')->assertJsonPath('recent.0.kind', 'out')->assertJsonPath('recent.0.fee', '40.00')
            ->assertJsonPath('recent.1.plate', 'TN01AA0003')->assertJsonPath('recent.1.kind', 'in')->assertJsonPath('recent.1.fee', null);
        $this->assertLessThanOrEqual(8, count(DB::getQueryLog()));
    }

    public function test_vehicles_inside_are_found_by_part_of_a_plate_or_token(): void
    {
        $this->enterElsewhere();
        $this->enter('TN01AB1234', 180, 'A-7EC1');
        $this->enter('KA05MN7781', 30, 'A-7EC2');

        $this->getJson('/api/visits/inside')->assertOk()->assertJsonCount(2, 'visits')
            ->assertJsonPath('visits.0.plate', 'TN01AB1234')->assertJsonPath('visits.0.fee', 40)->assertJsonPath('visits.0.minutes', 180);

        foreach (['ab 12' => 'TN01AB1234', 'a-7ec2' => 'KA05MN7781', '7781' => 'KA05MN7781'] as $search => $plate) {
            $this->getJson('/api/visits/inside?search='.urlencode($search))->assertJsonCount(1, 'visits')->assertJsonPath('visits.0.plate', $plate);
        }
        foreach (['9999', '%', '-'] as $search) {
            $this->getJson('/api/visits/inside?search='.urlencode($search))->assertOk()->assertJsonCount(0, 'visits');
        }
    }
}
