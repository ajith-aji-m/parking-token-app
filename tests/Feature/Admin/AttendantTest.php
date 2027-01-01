<?php

namespace Tests\Feature\Admin;

use App\Models\Lot;
use App\Models\Payment;
use App\Models\Shift;
use App\Models\User;
use App\Models\VehicleType;
use App\Models\Visit;
use Illuminate\Support\Facades\Hash;

class AttendantTest extends AdminTestCase
{
    public function test_admin_can_add_an_attendant_to_a_branch(): void
    {
        $this->actingAs($this->admin)->post('/attendants', [
            'name' => 'Ravi Kumar', 'phone' => '9876543210', 'lot_id' => $this->lot->id, 'pin' => '4321',
        ])->assertRedirect('/attendants');

        $ravi = User::where('phone', '9876543210')->firstOrFail();
        $this->assertSame('attendant', $ravi->role->value);
        $this->assertSame($this->lot->id, $ravi->lot_id);
        $this->assertTrue(Hash::check('4321', $ravi->pin_hash));
    }

    public function test_attendant_needs_a_valid_phone_pin_and_own_branch(): void
    {
        $other = Lot::factory()->create();

        $this->actingAs($this->admin)->post('/attendants', [
            'name' => 'X', 'phone' => '12345', 'lot_id' => $other->id, 'pin' => '12',
        ])->assertSessionHasErrors(['phone', 'lot_id', 'pin']);
    }

    public function test_admin_can_move_an_attendant_and_keep_the_pin(): void
    {
        $attendant = User::factory()->attendant($this->lot)->create();
        $second = Lot::factory()->create(['organisation_id' => $this->admin->organisation_id]);

        $this->actingAs($this->admin)->put("/attendants/{$attendant->id}", [
            'name' => $attendant->name, 'phone' => $attendant->phone, 'lot_id' => $second->id, 'pin' => '',
        ])->assertRedirect('/attendants');

        $attendant->refresh();
        $this->assertSame($second->id, $attendant->lot_id);
        $this->assertTrue(Hash::check('1234', $attendant->pin_hash));
    }

    public function test_admin_can_switch_an_attendant_off_and_on(): void
    {
        $attendant = User::factory()->attendant($this->lot)->create();

        $this->actingAs($this->admin)->patch("/attendants/{$attendant->id}/toggle");
        $this->assertFalse($attendant->refresh()->active);

        $this->actingAs($this->admin)->patch("/attendants/{$attendant->id}/toggle");
        $this->assertTrue($attendant->refresh()->active);
    }

    public function test_switching_off_is_blocked_while_a_shift_is_open(): void
    {
        $attendant = User::factory()->attendant($this->lot)->create();
        $shift = $this->openShift($attendant, cash: 30);

        $this->actingAs($this->admin)->patch("/attendants/{$attendant->id}/toggle")->assertSessionHasErrors('shift');

        $this->assertTrue($attendant->refresh()->active);
        $this->assertNull($shift->refresh()->ended_at);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'attendant.disabled']);
    }

    public function test_admin_can_end_the_shift_and_switch_off_together(): void
    {
        $attendant = User::factory()->attendant($this->lot)->create();
        $shift = $this->openShift($attendant, cash: 30, upi: 20);
        // Moved since the shift started: the shift at the old branch still counts.
        $attendant->update(['lot_id' => Lot::factory()->create(['organisation_id' => $this->admin->organisation_id])->id]);

        $this->actingAs($this->admin)->patch("/attendants/{$attendant->id}/toggle", ['end_shift' => true])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn ($m) => str_contains($m, '₹30.00 cash'));

        $this->assertFalse($attendant->refresh()->active);
        $shift->refresh();
        $this->assertNotNull($shift->ended_at);
        $this->assertSame('30.00', $shift->cash_expected);
        $this->assertSame('20.00', $shift->upi_total);
        $this->assertDatabaseHas('audit_logs', ['action' => 'shift.ended', 'subject_id' => $shift->id, 'user_id' => $this->admin->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'attendant.disabled', 'subject_id' => $attendant->id]);

        // A repeated click must not switch them back on.
        $this->actingAs($this->admin)->patch("/attendants/{$attendant->id}/toggle", ['end_shift' => true]);
        $this->assertFalse($attendant->refresh()->active);
    }

    public function test_an_ended_shift_does_not_block_switching_off(): void
    {
        $attendant = User::factory()->attendant($this->lot)->create();
        $this->openShift($attendant)->update(['ended_at' => now()]);

        $this->actingAs($this->admin)->patch("/attendants/{$attendant->id}/toggle")->assertSessionHasNoErrors();
        $this->assertFalse($attendant->refresh()->active);
    }

    public function test_list_shows_the_open_shift_and_its_cash(): void
    {
        $attendant = User::factory()->attendant($this->lot)->create();
        $shift = $this->openShift($attendant, cash: 30, upi: 20);

        $this->actingAs($this->admin)->get('/attendants')->assertInertia(fn ($page) => $page
            ->where('attendants.data.0.open_shift.id', $shift->id)
            ->where('attendants.data.0.open_shift.cash_so_far', '30.00'));
    }

    public function test_admin_cannot_change_another_organisations_attendant(): void
    {
        $attendant = User::factory()->attendant(Lot::factory()->create())->create();

        $this->actingAs($this->admin)->patch("/attendants/{$attendant->id}/toggle")->assertNotFound();
    }

    public function test_list_filters_by_branch(): void
    {
        User::factory()->attendant($this->lot)->count(2)->create();
        $second = Lot::factory()->create(['organisation_id' => $this->admin->organisation_id]);
        User::factory()->attendant($second)->create();

        $this->actingAs($this->admin)->get("/attendants?branch={$second->id}")
            ->assertInertia(fn ($page) => $page->has('attendants.data', 1));
    }

    private function openShift(User $attendant, int $cash = 0, int $upi = 0): Shift
    {
        $shift = Shift::create(['user_id' => $attendant->id, 'lot_id' => $attendant->lot_id, 'started_at' => now()->subHours(3)]);
        $type = VehicleType::factory()->create(['lot_id' => $attendant->lot_id]);

        foreach (array_filter(['cash' => $cash, 'upi' => $upi]) as $method => $amount) {
            $visit = Visit::create([
                'lot_id' => $attendant->lot_id, 'plate' => 'TN09AB1234', 'vehicle_type_id' => $type->id, 'token_no' => "T-{$method}",
                'entry_at' => now()->subHours(2), 'exit_at' => now(), 'status' => 'exited', 'fee' => $amount,
            ]);
            Payment::create([
                'visit_id' => $visit->id, 'lot_id' => $attendant->lot_id, 'shift_id' => $shift->id, 'user_id' => $attendant->id,
                'amount' => $amount, 'method' => $method, 'paid_at' => now(),
            ]);
        }

        return $shift;
    }
}
