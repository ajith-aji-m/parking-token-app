<?php

namespace Tests\Feature\Admin;

use App\Models\Lot;
use App\Models\Payment;
use App\Models\User;
use App\Models\VehicleType;
use App\Models\Visit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class PaymentListTest extends AdminTestCase
{
    private int $token = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-20 12:00', 'Asia/Kolkata'));
        $this->actingAs($this->admin);
    }

    private function pay(string $paidAt, float $amount, string $method = 'cash', ?Lot $lot = null): Payment
    {
        $lot ??= $this->lot;
        $type = $lot->vehicleTypes()->first() ?? VehicleType::factory()->create(['lot_id' => $lot->id]);
        $at = Carbon::parse($paidAt, 'Asia/Kolkata')->utc();
        $visit = Visit::create([
            'lot_id' => $lot->id, 'plate' => 'TN09AB1234', 'vehicle_type_id' => $type->id, 'token_no' => 'T-'.++$this->token,
            'entry_at' => $at->copy()->subHour(), 'exit_at' => $at, 'status' => 'exited', 'fee' => $amount,
        ]);

        return Payment::create([
            'visit_id' => $visit->id, 'lot_id' => $lot->id, 'amount' => $amount, 'method' => $method, 'paid_at' => $at,
            'user_id' => User::factory()->attendant($lot)->create()->id,
        ]);
    }

    public function test_daily_totals_use_the_branchs_own_day(): void
    {
        $second = Lot::factory()->create(['organisation_id' => $this->admin->organisation_id, 'name' => 'Airport Lot']);
        $this->pay('2027-03-19 00:10', 30); // the 18th in UTC
        $this->pay('2027-03-19 23:50', 20.5);
        $this->pay('2027-03-19 12:00', 50, 'upi');
        $this->pay('2027-03-20 09:00', 40, 'online');
        $this->pay('2027-03-19 10:00', 70, lot: $second);
        $this->pay('2027-03-19 10:00', 999, lot: Lot::factory()->create());

        $this->get('/payments')->assertOk()->assertInertia(fn ($page) => $page
            ->component('payments/index')
            ->has('days', 3)
            ->where('days.0.period', '2027-03-20')->where('days.0.cash', '0')->where('days.0.upi', '40.00')
            ->where('days.1.branch', 'Airport Lot')->where('days.1.total', '70.00')
            ->where('days.2.period', '2027-03-19')->where('days.2.cash', '50.50')->where('days.2.upi', '50.00')
            ->where('days.2.total', '100.50')->where('days.2.payments', 3));
    }

    public function test_list_filters_by_method_branch_and_dates(): void
    {
        $second = Lot::factory()->create(['organisation_id' => $this->admin->organisation_id]);
        $cash = $this->pay('2027-03-20 09:00', 30);
        $upi = $this->pay('2027-03-20 10:00', 40, 'upi');
        $other = $this->pay('2027-03-20 11:00', 50, lot: $second);
        $old = $this->pay('2027-03-10 09:00', 60);

        $ids = fn (Payment ...$expected) => fn ($page) => $page->where('payments.data', fn ($rows) => collect($rows)->pluck('id')->all() === collect($expected)->pluck('id')->all());
        $this->get('/payments')->assertInertia($ids($other, $upi, $cash));
        $this->get('/payments?method=upi')->assertInertia($ids($upi));
        $this->get("/payments?method=cash&branch={$second->id}")->assertInertia($ids($other));
        $this->get('/payments?from=2027-03-10&to=2027-03-10')->assertInertia($ids($old));
        $this->get('/payments?method=card')->assertSessionHasErrors('method');
        $this->get('/payments?branch='.Lot::factory()->create()->id)->assertNotFound();
    }

    public function test_range_is_limited_and_queries_do_not_grow(): void
    {
        $this->get('/payments?from=2026-01-01&to=2027-03-20')->assertInertia(fn ($page) => $page->where('filters.from', '2027-02-18'));

        $count = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get('/payments')->assertOk();

            return count(DB::getQueryLog());
        };
        $this->pay('2027-03-20 09:00', 30);
        $one = $count();
        foreach (range(1, 5) as $i) {
            $this->pay('2027-03-20 09:00', 30);
        }
        $this->assertSame($one, $count());
    }
}
