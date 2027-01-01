<?php

namespace Tests\Feature\Admin;

use App\Models\Lot;
use App\Models\VehicleType;
use App\Models\Visit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class VisitHistoryTest extends AdminTestCase
{
    private int $token = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-20 12:00', 'Asia/Kolkata'));
        $this->actingAs($this->admin);
    }

    private function visit(string $plate, string $entryAt, string $status = 'exited', ?Lot $lot = null): Visit
    {
        $lot ??= $this->lot;
        $type = $lot->vehicleTypes()->first() ?? VehicleType::factory()->create(['lot_id' => $lot->id]);
        $entry = Carbon::parse($entryAt, 'Asia/Kolkata')->utc();

        return Visit::create([
            'lot_id' => $lot->id, 'plate' => $plate, 'vehicle_type_id' => $type->id, 'token_no' => 'T-'.++$this->token, 'entry_at' => $entry, 'status' => $status,
            ...($status === 'exited' ? ['exit_at' => $entry->copy()->addHour(), 'minutes' => 60, 'fee' => 30] : []),
        ]);
    }

    private function assertFinds(array $plates, array $query): void
    {
        $this->get('/visits/history?'.http_build_query($query))->assertOk()->assertInertia(fn ($page) => $page
            ->component('visits/history')
            ->where('visits.data', fn ($rows) => collect($rows)->pluck('plate')->all() === $plates));
    }

    public function test_shows_the_last_seven_days_newest_first_by_default(): void
    {
        $this->visit('TN01A0001', '2027-03-14 00:10');
        $this->visit('TN01A0002', '2027-03-20 09:00');
        $this->visit('TN01A0003', '2027-03-13 23:50');

        $this->assertFinds(['TN01A0002', 'TN01A0001'], []);
    }

    public function test_plate_search_matches_the_start_across_all_dates(): void
    {
        $this->visit('TN09AB1234', '2026-01-05 10:00');
        $this->visit('TN09CD5678', '2027-03-19 10:00');
        $this->visit('KA01TN0900', '2027-03-19 11:00');

        $this->assertFinds(['TN09CD5678', 'TN09AB1234'], ['plate' => 'tn 09']);
        $this->assertFinds(['TN09AB1234'], ['plate' => 'TN-09-AB', 'to' => '2026-12-31']);
    }

    public function test_dates_are_whole_days_in_the_branchs_time_zone(): void
    {
        $this->visit('TN01A0001', '2027-02-01 00:05'); // still 31 January in UTC
        $this->visit('TN01A0002', '2027-02-02 23:55');
        $this->visit('TN01A0003', '2027-02-03 00:05');

        $this->assertFinds(['TN01A0002', 'TN01A0001'], ['from' => '2027-02-01', 'to' => '2027-02-02', 'branch' => $this->lot->id]);
        $this->get('/visits/history?from=2027-02-03&to=2027-02-01')->assertSessionHasErrors('to');
    }

    public function test_filters_by_branch_and_status_within_the_organisation(): void
    {
        $second = Lot::factory()->create(['organisation_id' => $this->admin->organisation_id]);
        $foreign = Lot::factory()->create();
        $this->visit('TN01A0001', '2027-03-20 08:00');
        $this->visit('TN01A0002', '2027-03-20 09:00', 'inside');
        $this->visit('TN01A0003', '2027-03-20 10:00', 'closed_no_exit', $second);
        $this->visit('TN01A0004', '2027-03-20 11:00', lot: $foreign);

        $this->assertFinds(['TN01A0003', 'TN01A0002', 'TN01A0001'], []);
        $this->assertFinds(['TN01A0003'], ['branch' => $second->id]);
        $this->assertFinds(['TN01A0002'], ['status' => 'inside']);
        $this->assertFinds([], ['branch' => $second->id, 'status' => 'exited']);
        $this->get("/visits/history?branch={$foreign->id}")->assertNotFound();
        $this->get('/visits/history?status=nope')->assertSessionHasErrors('status');
    }

    public function test_paginates_keeping_filters_with_a_fixed_number_of_queries(): void
    {
        $count = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get('/visits/history?plate=TN01')->assertOk();

            return count(DB::getQueryLog());
        };

        $this->visit('TN01A0000', '2027-03-20 08:00');
        $count(); // the first request also loads the admin's organisation
        $one = $count();
        foreach (range(1, 24) as $i) {
            $this->visit(sprintf('TN01A%04d', $i), '2027-03-19 08:00');
        }

        $this->assertSame($one, $count());
        $this->get('/visits/history?plate=TN01&page=2')->assertInertia(fn ($page) => $page
            ->has('visits.data', 5)
            ->where('visits.prev_page_url', fn ($url) => str_contains($url, 'plate=TN01')));
    }
}
