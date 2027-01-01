<?php

namespace Tests\Feature\Admin;

use App\Models\Lot;
use App\Models\Payment;
use App\Models\VehicleType;
use App\Models\Visit;
use Illuminate\Support\Carbon;

class ReportTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-20 12:00', 'Asia/Kolkata'));
        $this->actingAs($this->admin);
    }

    /** A stay that started and, unless it is still inside, was paid for at branch time. */
    private function stay(string $in, ?string $out, float $paid = 30, string $method = 'cash', ?Lot $lot = null, string $status = 'exited'): Visit
    {
        static $token = 0;
        $lot ??= $this->lot;
        $type = $lot->vehicleTypes()->first() ?? VehicleType::factory()->create(['lot_id' => $lot->id]);
        $in = Carbon::parse($in, 'Asia/Kolkata')->utc();
        $out = $out ? Carbon::parse($out, 'Asia/Kolkata')->utc() : null;
        $visit = Visit::create([
            'lot_id' => $lot->id, 'plate' => 'TN09AB1234', 'vehicle_type_id' => $type->id, 'token_no' => 'T-'.++$token,
            'entry_at' => $in, 'exit_at' => $out, 'status' => $out ? $status : 'inside', 'fee' => $out ? $paid : null,
        ]);
        if ($out && $paid > 0) {
            Payment::create(['visit_id' => $visit->id, 'lot_id' => $lot->id, 'amount' => $paid, 'method' => $method, 'paid_at' => $out]);
        }

        return $visit;
    }

    public function test_daily_and_monthly_totals_per_branch(): void
    {
        $second = Lot::factory()->create(['organisation_id' => $this->admin->organisation_id, 'name' => 'Airport Lot']);
        $this->stay('2027-02-28 22:00', '2027-03-01 00:10', 30); // still February in UTC
        $this->stay('2027-02-28 20:00', '2027-02-28 23:50', 40, 'upi');
        $this->stay('2027-03-01 10:00', '2027-03-01 11:00', 50.5, lot: $second);
        $this->stay('2027-03-01 10:00', '2027-03-01 11:00', 999, lot: Lot::factory()->create());

        $this->get('/reports')->assertOk()->assertInertia(fn ($page) => $page->component('reports/index')
            ->has('periods', 30)->where('periods.0', '2027-02-19')->where('periods.29', '2027-03-20')
            ->has('rows', 3)
            ->where('rows.0.period', '2027-03-01')->where('rows.0.branch', 'Airport Lot')->where('rows.0.total', '50.50')
            ->where('rows.1.cash', '30.00')
            ->where('rows.2.period', '2027-02-28')->where('rows.2.upi', '40.00'));

        $this->get("/reports?by=month&branch={$this->lot->id}&from=2027-02-10&to=2027-03-05")->assertInertia(fn ($page) => $page
            ->where('periods', ['2027-02', '2027-03'])
            ->where('filters.from', '2027-02-01')->where('filters.to', '2027-03-31')
            ->has('rows', 2)
            ->where('rows.0.period', '2027-03')->where('rows.0.total', '30.00')
            ->where('rows.1.period', '2027-02')->where('rows.1.total', '40.00'));
    }

    public function test_busiest_hours_use_branch_time(): void
    {
        $london = Lot::factory()->create(['organisation_id' => $this->admin->organisation_id, 'timezone' => 'Europe/London']);
        $this->stay('2027-03-10 09:15', '2027-03-10 10:00');
        $this->stay('2027-03-12 09:59', null);
        $this->stay('2027-03-12 09:30', '2027-03-12 09:31', 0, status: 'cancelled');
        $this->stay('2027-03-12 14:30', '2027-03-12 15:00', lot: $london); // 9:00 in London
        $this->stay('2027-03-12 00:05', '2027-03-12 01:00');
        $this->stay('2027-01-01 09:00', '2027-01-01 10:00'); // before the range

        $this->get('/reports')->assertInertia(fn ($page) => $page->has('hours', 24)
            ->where('hours.0', 1)->where('hours.9', 3)->where('hours', fn ($hours) => collect($hours)->sum() === 4));
    }

    public function test_long_stays_use_each_branch_limit_and_count_vehicles_still_inside(): void
    {
        $patient = Lot::factory()->create(['organisation_id' => $this->admin->organisation_id, 'open_ticket_hours' => 48]);
        $out = $this->stay('2027-03-10 08:00', '2027-03-10 22:00', 150);
        $inside = $this->stay('2027-03-18 12:00', null);
        $this->stay('2027-03-10 08:00', '2027-03-10 20:00'); // exactly 12 hours
        $this->stay('2027-03-10 08:00', '2027-03-11 08:00', lot: $patient);
        $this->stay('2027-03-10 08:00', '2027-03-11 08:00', 0, status: 'cancelled');

        $this->get('/reports')->assertInertia(fn ($page) => $page->has('longStays.data', 2)
            ->where('longStays.data.0.id', $inside->id)->where('longStays.data.0.minutes', 2880)->where('longStays.data.0.status', 'inside')
            ->where('longStays.data.1.id', $out->id)->where('longStays.data.1.minutes', 840)->where('longStays.data.1.fee', '150.00'));
    }

    public function test_ranges_are_limited_and_other_branches_are_hidden(): void
    {
        $this->get('/reports?from=2020-01-01')->assertInertia(fn ($page) => $page->has('periods', 92));
        $this->get('/reports?by=month&from=2020-01-01')->assertInertia(fn ($page) => $page->has('periods', 24));
        $this->get('/reports?from=2027-03-25')->assertInertia(fn ($page) => $page->where('periods', ['2027-03-20']));
        $this->get('/reports?from=2027-03-02&to=2027-03-01')->assertSessionHasErrors('to');
        $this->get('/reports?branch='.Lot::factory()->create()->id)->assertNotFound();
    }
}
