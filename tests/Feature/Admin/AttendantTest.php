<?php

namespace Tests\Feature\Admin;

use App\Models\Lot;
use App\Models\User;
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
}
