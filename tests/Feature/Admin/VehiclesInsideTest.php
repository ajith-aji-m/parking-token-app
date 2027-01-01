<?php

namespace Tests\Feature\Admin;

use App\Enums\PaymentMethod;
use App\Events\LotActivity;
use App\Models\Lot;
use App\Models\RateRule;
use App\Models\User;
use App\Models\VehicleType;
use App\Models\Visit;
use App\Services\VisitService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

class VehiclesInsideTest extends AdminTestCase
{
    private User $ravi;

    private VehicleType $car;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([LotActivity::class]);
        $this->freezeSecond();
        $this->ravi = User::factory()->attendant($this->lot)->create(['name' => 'Ravi']);
        $this->car = VehicleType::factory()->create(['lot_id' => $this->lot->id, 'name' => 'Car']);
        RateRule::factory()->create(['vehicle_type_id' => $this->car->id]); // ₹30 for 2 h, then ₹10 an hour, ₹150 a day
        $this->actingAs($this->admin);
    }

    private function enter(string $plate, int $minutesAgo, ?VehicleType $type = null): Visit
    {
        $type ??= $this->car;

        return app(VisitService::class)->recordEntry($type->lot, $this->ravi, [
            'plate' => $plate, 'vehicle_type_id' => $type->id, 'entry_at' => now()->subMinutes($minutesAgo),
        ]);
    }

    public function test_lists_open_tickets_longest_first_with_fee_so_far(): void
    {
        $this->enter('TN01AA0001', 200);
        $this->enter('TN01AA0002', 13 * 60);
        $gone = $this->enter('TN01AA0003', 60);
        app(VisitService::class)->recordExit($gone, $this->ravi, PaymentMethod::Cash);

        $this->get("/visits/inside?branch={$this->lot->id}")->assertOk()->assertInertia(fn ($page) => $page
            ->component('visits/inside')
            ->where('stats', ['inside' => 2, 'longStays' => 1])
            ->has('visits.data', 2)
            ->where('visits.data.0.plate', 'TN01AA0002')
            ->where('visits.data.0.long_stay', true)
            ->where('visits.data.0.fee', 140) // 30 + 11 x 10
            ->where('visits.data.1.plate', 'TN01AA0001')
            ->where('visits.data.1.long_stay', false)
            ->where('visits.data.1.minutes', 200)
            ->where('visits.data.1.fee', 50)
            ->where('visits.data.1.vehicle_type', 'Car')
            ->where('visits.data.1.attendant', 'Ravi'));
    }

    public function test_fee_uses_the_rate_from_time_in_and_matches_the_exit(): void
    {
        $visit = $this->enter('TN01AA0001', 200);
        RateRule::factory()->create(['vehicle_type_id' => $this->car->id, 'first_fee' => 99, 'valid_from' => now()->subHour()]);
        $van = VehicleType::factory()->create(['lot_id' => $this->lot->id, 'name' => 'Van']);
        $this->enter('TN01AA0002', 30, $van);

        $this->get('/visits/inside')->assertInertia(fn ($page) => $page
            ->where('visits.data.0.fee', 50)
            ->where('visits.data.1.fee', null)); // no rate set

        $this->assertSame('50.00', app(VisitService::class)->recordExit($visit, $this->ravi, PaymentMethod::Cash)->fee);
    }

    public function test_long_stay_limit_is_per_branch_and_branches_are_scoped(): void
    {
        $strict = Lot::factory()->create(['organisation_id' => $this->admin->organisation_id, 'open_ticket_hours' => 2]);
        $this->enter('TN01AA0001', 180);
        $this->enter('TN01AA0002', 180, VehicleType::factory()->create(['lot_id' => $strict->id]));
        $foreign = VehicleType::factory()->create();
        $this->enter('TN01AA0003', 180, $foreign);

        $this->get('/visits/inside')->assertInertia(fn ($page) => $page->where('stats', ['inside' => 2, 'longStays' => 1])->has('visits.data', 2));
        $this->get("/visits/inside?branch={$strict->id}")->assertInertia(fn ($page) => $page->has('visits.data', 1)->where('visits.data.0.long_stay', true));
        $this->get("/visits/inside?branch={$foreign->lot_id}")->assertNotFound();
    }

    public function test_list_is_paginated_with_a_fixed_number_of_queries(): void
    {
        $count = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get('/visits/inside')->assertOk();

            return count(DB::getQueryLog());
        };

        $this->enter('TN01AA0000', 5);
        $count(); // the first request also loads the admin's organisation
        $one = $count();
        foreach (range(1, 24) as $i) {
            $this->enter(sprintf('TN01AB%04d', $i), $i * 10);
        }

        $this->assertSame($one, $count());
        $this->get('/visits/inside?page=2')->assertInertia(fn ($page) => $page->has('visits.data', 5)->where('visits.total', 25));
    }
}
