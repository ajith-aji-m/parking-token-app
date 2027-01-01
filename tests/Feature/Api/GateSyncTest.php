<?php

namespace Tests\Feature\Api;

use App\Enums\VisitStatus;
use App\Models\AttendantSession;
use App\Models\Lot;
use App\Models\Payment;
use App\Models\User;
use App\Models\VehicleType;
use App\Models\Visit;
use App\Services\ShiftService;
use App\Services\VisitService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

class GateSyncTest extends GateTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-10 06:00:00');
    }

    private function entry(array $data = []): array
    {
        return [...[
            'type' => 'entry', 'id' => (string) Str::uuid(), 'lot_id' => $this->lot->id, 'plate' => 'TN 01 AB 1234',
            'vehicle_type_id' => $this->car->id, 'token_no' => 'A-'.Str::random(6), 'at' => now()->subHours(3)->toIso8601String(),
        ], ...$data];
    }

    private function exit(string $visitId, array $data = []): array
    {
        // 3 hours: ₹30 for the first two and ₹10 for the third.
        return [...['type' => 'exit', 'id' => $visitId, 'payment_id' => (string) Str::uuid(), 'method' => 'cash', 'fee' => 40, 'at' => now()->toIso8601String()], ...$data];
    }

    /** @return list<array<string, mixed>> */
    private function sync(array ...$rows): array
    {
        return $this->postJson('/api/sync', ['rows' => $rows])->assertOk()->assertJsonCount(count($rows), 'results')->json('results');
    }

    public function test_a_batch_is_applied_once_however_often_it_is_sent(): void
    {
        $in = $this->entry(['at' => '2027-01-10T08:30:00.000+05:30']);
        $batch = [$in, $this->exit($in['id'], ['at' => '2027-01-10T06:00:00Z'])];

        $first = $this->sync(...$batch);
        $this->assertSame(['applied', 'applied'], array_column($first, 'status'));
        $this->assertSame(['status' => 'exited', 'token_no' => $in['token_no'], 'plate' => 'TN01AB1234', 'fee' => '40.00'], $first[1]['visit']);
        $this->assertFalse($first[1]['fee_mismatch']);

        $this->assertSame(['duplicate', 'duplicate'], array_column($this->sync(...$batch), 'status'));
        $this->assertDatabaseCount('visits', 1);
        $this->assertDatabaseCount('payments', 1);
        $this->assertSame('2027-01-10T03:00:00Z', Visit::sole()->entry_at->toIso8601ZuluString());
    }

    /** An entry 3 hours ago (₹40) that the driver has paid $amount for from the ticket page. */
    private function paidEntry(float $amount): array
    {
        $in = $this->entry();
        $this->sync($in);
        Visit::find($in['id'])->payments()->create(['lot_id' => $this->lot->id, 'amount' => $amount, 'method' => 'online', 'gateway_ref' => Str::random(), 'paid_at' => now()]);

        return $in;
    }

    public function test_an_exit_after_an_online_payment_saves_only_what_was_left(): void
    {
        $in = $this->paidEntry(30);
        $out = $this->sync($this->exit($in['id'], ['collected' => 10]))[0];

        $this->assertSame('40.00', $out['visit']['fee']);
        $this->assertFalse($out['fee_mismatch']);
        $this->assertEquals(0, $out['overpaid']);
        $this->assertDatabaseHas('payments', ['visit_id' => $in['id'], 'method' => 'cash', 'amount' => 10]);

        $in = $this->paidEntry(40);
        $this->assertEquals(0, $this->sync($this->exit($in['id'], ['collected' => 0]))[0]['overpaid']);
        $this->assertDatabaseMissing('payments', ['visit_id' => $in['id'], 'method' => 'cash']);
    }

    public function test_cash_an_offline_phone_took_twice_is_saved_and_reported(): void
    {
        $shift = app(ShiftService::class)->start($this->ravi);
        $in = $this->paidEntry(40);
        $row = $this->exit($in['id'], ['collected' => 40]); // it didn't know of the online payment

        $this->assertEquals(40, $this->sync($row)[0]['overpaid']);
        $this->assertSame('duplicate', $this->sync($row)[0]['status']);
        $this->assertSame('40.00', app(ShiftService::class)->end($shift, $this->ravi)->cash_expected);
    }

    public function test_collected_never_changes_an_ordinary_payment(): void
    {
        foreach ([0, 10, 500] as $collected) {
            $in = $this->entry(['plate' => "TN{$collected}"]);
            $this->sync($in, $this->exit($in['id'], ['collected' => $collected]));
            $this->assertDatabaseHas('payments', ['visit_id' => $in['id'], 'amount' => 40]);
        }
    }

    public function test_a_free_exit_sent_twice_is_a_duplicate(): void
    {
        $this->rule->update(['grace_minutes' => 600]);
        $in = $this->entry();
        $out = $this->exit($in['id'], ['fee' => 0]);
        $this->sync($in, $out);

        $this->assertSame('duplicate', $this->sync($out)[0]['status']);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_a_bad_row_does_not_stop_the_others(): void
    {
        $good = $this->entry();
        $results = $this->sync(
            ['type' => 'dance'],
            $this->entry(['at' => '2027-01-10 03:00']),
            $this->entry(['plate' => '--']),
            $this->entry(['vehicle_type_id' => VehicleType::factory()->create()->id]),
            $this->entry(['at' => now()->addHour()->toIso8601String()]),
            $this->exit((string) Str::uuid()),
            $this->exit('x', ['method' => 'online']),
            $good,
            $this->exit($good['id'], ['at' => now()->subHours(4)->toIso8601String()]),
        );

        $this->assertSame(['rejected', 'rejected', 'rejected', 'rejected', 'retry', 'retry', 'rejected', 'applied', 'rejected'], array_column($results, 'status'));
        $this->assertSame('clock_ahead', $results[4]['code']);
        $this->assertSame('unknown_visit', $results[5]['code']);
        $this->assertDatabaseCount('visits', 1);

        $this->postJson('/api/sync', ['rows' => []])->assertUnprocessable();
        $this->postJson('/api/sync', ['rows' => array_fill(0, 201, [])])->assertUnprocessable();
    }

    public function test_the_server_fee_wins_and_a_difference_is_recorded(): void
    {
        $in = $this->entry();
        $result = $this->sync($in, $this->exit($in['id'], ['fee' => 30]))[1];

        $this->assertTrue($result['fee_mismatch']);
        $this->assertSame('40.00', $result['visit']['fee']);
        $this->assertSame('40.00', Payment::sole()->amount);
        $this->assertDatabaseHas('audit_logs', ['visit_id' => $in['id'], 'action' => 'visit.fee_mismatch', 'old_value' => '30.00', 'new_value' => '40.00']);
    }

    public function test_a_late_payment_joins_the_shift_it_was_taken_in(): void
    {
        $shifts = app(ShiftService::class);
        $this->travelTo('2027-01-10 04:00:00');
        $shift = $shifts->start($this->ravi);
        $this->travelTo('2027-01-10 07:00:00');
        $shifts->check($shifts->end($shift, $this->ravi), $this->admin, 40);
        $this->assertSame('40.00', $shift->fresh()->difference);
        $this->travelTo('2027-01-10 08:00:00');
        $next = $shifts->start($this->ravi);

        $in = $this->entry(['at' => '2027-01-10T03:00:00Z']);
        $this->sync($in, $this->exit($in['id'], ['at' => '2027-01-10T06:00:00Z']));

        $shift->refresh();
        $this->assertSame([$shift->id, '40.00', '0.00'], [Payment::sole()->shift_id, $shift->cash_expected, $shift->difference]);
        $this->assertNotNull($shift->checked_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'shift.late_payment', 'subject_id' => $shift->id, 'old_value' => '0.00', 'new_value' => '40.00']);

        // Taken between shifts: it goes to the one that is open now.
        $in = $this->entry(['at' => '2027-01-10T04:30:00Z', 'plate' => 'TN02']);
        $this->sync($in, $this->exit($in['id'], ['at' => '2027-01-10T07:30:00Z']));
        $this->assertSame(1, $next->payments()->count());
    }

    public function test_an_older_entry_that_arrives_late_does_not_close_the_newer_ticket(): void
    {
        $newer = $this->entry(['at' => now()->subHour()->toIso8601String()]);
        $older = $this->entry(['at' => now()->subHours(5)->toIso8601String()]);
        $results = $this->sync($newer, $older);

        $this->assertSame(['inside', 'closed_no_exit'], array_column(array_column($results, 'visit'), 'status'));
        $this->assertSame(VisitStatus::Inside, Visit::find($newer['id'])->status);

        // Its exit was on that phone too. The money taken still counts.
        $out = $this->exit($older['id'], ['at' => now()->subHours(2)->toIso8601String()]);
        $this->assertSame('exited', $this->sync($out)[0]['visit']['status']);
        $this->assertSame($older['id'], Payment::sole()->visit_id);
        $this->assertNull(Visit::find($older['id'])->closed_at);
        $this->assertDatabaseHas('audit_logs', ['visit_id' => $older['id'], 'action' => 'visit.exit_after_close', 'old_value' => 'closed_no_exit']);
    }

    public function test_a_second_or_cancelled_exit_is_refused_with_the_reason(): void
    {
        $in = $this->entry();
        $cancelled = $this->entry(['plate' => 'TN02']);
        $this->sync($in, $cancelled, $this->exit($in['id']));
        app(VisitService::class)->cancel(Visit::find($cancelled['id']), $this->admin, 'mistake');

        $kumar = User::factory()->attendant($this->lot)->create();
        Sanctum::actingAs($kumar, ['gate']);
        $results = $this->sync($this->exit($in['id']), $this->exit($cancelled['id']));

        $this->assertSame(['already_exited', 'cancelled'], array_column($results, 'code'));
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_two_offline_phones_with_the_same_token_both_keep_their_ticket(): void
    {
        $results = $this->sync($this->entry(['token_no' => 'A-0110-0001']), $this->entry(['token_no' => 'A-0110-0001', 'plate' => 'TN02']));

        $this->assertSame(['applied', 'applied'], array_column($results, 'status'));
        $this->assertSame('A-0110-0001', $results[0]['visit']['token_no']);
        $this->assertMatchesRegularExpression('/^A-0110-0001-[a-z0-9]{4}$/', $results[1]['visit']['token_no']);
    }

    public function test_rows_are_kept_to_branches_the_attendant_worked_at(): void
    {
        $second = Lot::factory()->create(['organisation_id' => $this->admin->organisation_id]);
        $foreign = Lot::factory()->create();
        $this->assertSame(['wrong_branch', 'wrong_branch'], array_column($this->sync($this->entry(['lot_id' => $second->id]), $this->entry(['lot_id' => $foreign->id])), 'code'));

        // Another branch's ticket can't be let out, and its id can't be reused.
        $type = VehicleType::factory()->create(['lot_id' => $second->id]);
        $there = app(VisitService::class)->recordEntry($second, User::factory()->attendant($second)->create(), ['plate' => 'TN03', 'vehicle_type_id' => $type->id, 'entry_at' => now()->subHour()]);
        $this->assertSame(['unknown_visit', 'conflict'], array_column($this->sync($this->exit($there->id), $this->entry(['id' => $there->id])), 'code'));

        // Moved at 5:00. What was recorded here before then is still accepted, later rows are not.
        $session = fn (Lot $lot, string $at) => AttendantSession::create(['user_id' => $this->ravi->id, 'lot_id' => $lot->id, 'login_at' => Carbon::parse($at)]);
        $session($this->lot, '2027-01-10 01:00:00');
        $session($second, '2027-01-10 05:00:00');
        $this->ravi->update(['lot_id' => $second->id]);

        $in = $this->entry();
        $results = $this->sync($in, $this->exit($in['id'], ['at' => '2027-01-10T04:00:00Z', 'fee' => 30]), $this->entry(['at' => '2027-01-10T05:30:00Z']));
        $this->assertSame(['applied', 'applied', 'rejected'], array_column($results, 'status'));
    }
}
