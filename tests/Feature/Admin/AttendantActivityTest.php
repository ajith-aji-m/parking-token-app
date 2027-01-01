<?php

namespace Tests\Feature\Admin;

use App\Enums\PaymentMethod;
use App\Events\LotActivity;
use App\Models\AttendantSession;
use App\Models\Lot;
use App\Models\RateRule;
use App\Models\User;
use App\Models\VehicleType;
use App\Services\VisitService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

class AttendantActivityTest extends AdminTestCase
{
    private Lot $mall;

    private User $ravi;

    private User $kumar;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([LotActivity::class]);
        // Now is 20 Dec 2026, 3:00 PM in India.
        $this->travelTo(Carbon::parse('2026-12-20 15:00', 'Asia/Kolkata'));

        $this->mall = Lot::factory()->create(['organisation_id' => $this->admin->organisation_id, 'name' => 'City Mall']);
        $this->ravi = User::factory()->attendant($this->lot)->create(['name' => 'Ravi']);
        $this->kumar = User::factory()->attendant($this->lot)->create(['name' => 'Kumar']);

        $car = VehicleType::factory()->create(['lot_id' => $this->lot->id, 'name' => 'Car']);
        RateRule::factory()->create(['vehicle_type_id' => $car->id]);
        $mallCar = VehicleType::factory()->create(['lot_id' => $this->mall->id, 'name' => 'Car']);
        RateRule::factory()->create(['vehicle_type_id' => $mallCar->id]);

        $v = app(VisitService::class);
        // In range at Central Station: Ravi lets in two cars and takes ₹50 cash for one; Kumar takes ₹30 by UPI.
        $one = $v->recordEntry($this->lot, $this->ravi, ['plate' => 'TN01AA0001', 'vehicle_type_id' => $car->id, 'entry_at' => '2026-12-19T09:00:00+05:30']);
        $v->recordExit($one, $this->ravi, PaymentMethod::Cash, Carbon::parse('2026-12-19 12:20', 'Asia/Kolkata'));
        $two = $v->recordEntry($this->lot, $this->ravi, ['plate' => 'TN01AA0002', 'vehicle_type_id' => $car->id, 'entry_at' => '2026-12-20T10:00:00+05:30']);
        $v->recordExit($two, $this->kumar, PaymentMethod::Upi, Carbon::parse('2026-12-20 11:00', 'Asia/Kolkata'));
        // Out of range: 10 Dec.
        $v->recordEntry($this->lot, $this->ravi, ['plate' => 'TN01AA0003', 'vehicle_type_id' => $car->id, 'entry_at' => '2026-12-10T10:00:00+05:30']);
        // Other branch: Ravi covered City Mall once.
        $v->recordEntry($this->mall, $this->ravi, ['plate' => 'TN01AA0004', 'vehicle_type_id' => $mallCar->id, 'entry_at' => '2026-12-19T18:00:00+05:30']);

        // Ravi's sessions at Central Station: 11 PM to 1 AM across the start of 18 Dec (1 h inside the range),
        // and one still open since 2 PM today (1 h so far).
        AttendantSession::create(['user_id' => $this->ravi->id, 'lot_id' => $this->lot->id,
            'login_at' => Carbon::parse('2026-12-17 23:00', 'Asia/Kolkata')->utc(), 'logout_at' => Carbon::parse('2026-12-18 01:00', 'Asia/Kolkata')->utc()]);
        AttendantSession::create(['user_id' => $this->ravi->id, 'lot_id' => $this->lot->id, 'login_at' => Carbon::parse('2026-12-20 14:00', 'Asia/Kolkata')->utc()]);
    }

    private function report(array $query = [])
    {
        return $this->actingAs($this->admin)->get(route('attendants.activity', $query));
    }

    public function test_report_shows_each_attendants_figures_for_the_range(): void
    {
        $this->report(['branch' => $this->lot->id, 'from' => '2026-12-18', 'to' => '2026-12-20'])
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('attendants/activity')
                ->has('rows.data', 2)
                ->where('rows.data.0.name', 'Kumar')
                ->where('rows.data.0.entries', 0)
                ->where('rows.data.0.exits', 1)
                ->where('rows.data.0.upi', 30)
                ->where('rows.data.1.name', 'Ravi')
                ->where('rows.data.1.entries', 2)
                ->where('rows.data.1.exits', 1)
                ->where('rows.data.1.cash', 50)
                ->where('rows.data.1.minutes', 120)
                ->where('totals.entries', 2)
                ->where('totals.exits', 2)
                ->where('totals.cash', 50)
                ->where('totals.upi', 30)
                ->where('totals.minutes', 120));
    }

    public function test_all_branches_includes_work_at_other_branches(): void
    {
        $this->report(['from' => '2026-12-18', 'to' => '2026-12-20', 'attendant' => $this->ravi->id])
            ->assertInertia(fn ($page) => $page->has('rows.data', 1)->where('rows.data.0.entries', 3));
    }

    public function test_branch_filter_lists_people_who_worked_there_even_if_moved_since(): void
    {
        $this->report(['branch' => $this->mall->id, 'from' => '2026-12-18', 'to' => '2026-12-20'])
            ->assertInertia(fn ($page) => $page->has('rows.data', 1)
                ->where('rows.data.0.name', 'Ravi')
                ->where('rows.data.0.entries', 1)
                ->where('rows.data.0.cash', 0)
                ->where('rows.data.0.minutes', 0));
    }

    public function test_default_range_is_the_last_seven_days(): void
    {
        $this->report()->assertInertia(fn ($page) => $page->where('filters.from', '2026-12-14')->where('filters.to', '2026-12-20'));
    }

    public function test_each_figure_is_one_query_however_many_attendants(): void
    {
        $count = function () {
            $admin = User::findOrFail($this->admin->id); // fresh, so each run loads the same relations
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($admin)->get(route('attendants.activity', ['from' => '2026-12-18', 'to' => '2026-12-20']))->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        $count(); // the first run also caches the branches
        $before = $count();
        User::factory()->count(6)->attendant($this->lot)->create();
        $this->assertSame($before, $count());
        $this->assertLessThanOrEqual(10, $before);
    }

    public function test_rows_are_paginated(): void
    {
        User::factory()->count(25)->attendant($this->lot)->create();

        $this->report()->assertInertia(fn ($page) => $page->has('rows.data', 20)->where('rows.total', 27));
    }

    public function test_other_organisations_and_bad_ranges_are_refused(): void
    {
        $otherLot = Lot::factory()->create();
        $otherAttendant = User::factory()->attendant($otherLot)->create();

        $this->report(['branch' => $otherLot->id])->assertSessionHasErrors('branch');
        $this->report(['attendant' => $otherAttendant->id])->assertSessionHasErrors('attendant');
        $this->report(['from' => '2026-12-20', 'to' => '2026-12-01'])->assertSessionHasErrors('to');
    }
}
