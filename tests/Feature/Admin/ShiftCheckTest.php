<?php

namespace Tests\Feature\Admin;

use App\Models\Lot;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ShiftCheckTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->admin);
    }

    private function shift(string $startedAt = '2027-03-20 09:00', array $with = [], ?Lot $lot = null): Shift
    {
        $lot ??= $this->lot;
        $start = Carbon::parse($startedAt, 'Asia/Kolkata')->utc();

        return Shift::create([
            'user_id' => User::factory()->attendant($lot)->create()->id, 'lot_id' => $lot->id,
            'started_at' => $start, 'ended_at' => $start->copy()->addHours(8), 'cash_expected' => 500, 'upi_total' => 120, ...$with,
        ]);
    }

    public function test_lists_shifts_by_branch_and_the_day_they_started(): void
    {
        $second = Lot::factory()->create(['organisation_id' => $this->admin->organisation_id]);
        $early = $this->shift('2027-03-20 00:10'); // still the 19th in UTC
        $late = $this->shift('2027-03-20 23:50');
        $this->shift('2027-03-21 00:10');
        $other = $this->shift('2027-03-20 12:00', lot: $second);
        $this->shift('2027-03-20 12:00', lot: Lot::factory()->create());

        $ids = fn (array $expected) => fn ($page) => $page->where('shifts.data', fn ($rows) => collect($rows)->pluck('id')->all() === $expected);
        $this->get('/shifts?date=2027-03-20')->assertInertia($ids([$late->id, $other->id, $early->id]));
        $this->get("/shifts?date=2027-03-20&branch={$second->id}")->assertInertia($ids([$other->id]));
        $this->get('/shifts')->assertInertia(fn ($page) => $page->has('shifts.data', 4)->where('shifts.data.0.cash', '500.00'));
        $this->get('/shifts?branch='.Lot::factory()->create()->id)->assertNotFound();
    }

    public function test_admin_checks_a_shift_with_the_cash_counted(): void
    {
        $shift = $this->shift();

        $this->patch("/shifts/{$shift->id}/check", ['cash_handed_over' => '480.50'])->assertSessionHasNoErrors();

        $shift->refresh();
        $this->assertSame('480.50', $shift->cash_handed_over);
        $this->assertSame('-19.50', $shift->difference);
        $this->assertSame($this->admin->id, $shift->checked_by_user_id);
        $this->assertNotNull($shift->checked_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'shift.checked', 'subject_id' => $shift->id, 'user_id' => $this->admin->id]);

        // Checked once: the amount is final.
        $this->patch("/shifts/{$shift->id}/check", ['cash_handed_over' => 500])->assertSessionHasErrors('cash_handed_over');
        $this->assertSame('480.50', $shift->refresh()->cash_handed_over);
    }

    public function test_an_open_shift_or_bad_amount_cannot_be_checked(): void
    {
        $open = $this->shift(with: ['ended_at' => null]);
        $this->patch("/shifts/{$open->id}/check", ['cash_handed_over' => 500])->assertSessionHasErrors('cash_handed_over');
        $this->assertNull($open->refresh()->checked_at);

        $ended = $this->shift();
        foreach ([null, -1, 'abc', 10.123] as $bad) {
            $this->patch("/shifts/{$ended->id}/check", ['cash_handed_over' => $bad])->assertSessionHasErrors('cash_handed_over');
        }
    }

    public function test_another_organisations_shift_is_not_found(): void
    {
        $foreign = $this->shift(lot: Lot::factory()->create());

        $this->patch("/shifts/{$foreign->id}/check", ['cash_handed_over' => 500])->assertNotFound();
    }

    public function test_the_list_runs_a_fixed_number_of_queries(): void
    {
        $count = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get('/shifts')->assertOk();

            return count(DB::getQueryLog());
        };
        $this->shift(with: ['checked_by_user_id' => $this->admin->id, 'checked_at' => now()]);
        $count(); // the first request also loads the admin's organisation
        $one = $count();
        foreach (range(1, 5) as $i) {
            $this->shift();
        }

        $this->assertSame($one, $count());
    }
}
