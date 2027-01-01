<?php

namespace Tests\Feature\Api;

use App\Enums\PaymentMethod;
use App\Models\Shift;
use App\Models\User;
use App\Services\ShiftService;
use App\Services\VisitService;

class GateShiftTest extends GateTestCase
{
    private function collect(PaymentMethod $method): void
    {
        $visits = app(VisitService::class);
        $visit = $visits->recordEntry($this->lot, $this->ravi, ['plate' => fake()->unique()->bothify('TN##??####'), 'vehicle_type_id' => $this->car->id, 'entry_at' => now()->subHour()]);
        $visits->recordExit($visit, $this->ravi, $method); // ₹30
    }

    public function test_a_shift_from_start_to_cash_handed_over(): void
    {
        $this->getJson('/api/shift')->assertOk()->assertExactJson(['shift' => null]);

        $id = $this->postJson('/api/shifts')->assertCreated()->assertJsonPath('shift.lot_id', $this->lot->id)->assertJsonPath('shift.cash_expected', '0.00')->json('shift.id');
        $this->postJson('/api/shifts')->assertOk()->assertJsonPath('shift.id', $id);

        $this->collect(PaymentMethod::Cash);
        $this->collect(PaymentMethod::Cash);
        $this->collect(PaymentMethod::Upi);
        $this->getJson('/api/shift')->assertJsonPath('shift.cash_expected', '60.00')->assertJsonPath('shift.upi_total', '30.00')->assertJsonPath('shift.ended_at', null);

        // A lost reply means the phone sends it again.
        foreach ([1, 2] as $try) {
            $this->postJson("/api/shifts/{$id}/end", ['cash_handed_over' => 55.5])->assertOk()
                ->assertJsonPath('shift.cash_expected', '60.00')->assertJsonPath('shift.difference', '-4.50');
        }
        $this->assertDatabaseCount('shifts', 1);
        $this->getJson('/api/shift')->assertJsonPath('shift', null);
    }

    public function test_bad_cash_leaves_the_shift_open(): void
    {
        $shift = app(ShiftService::class)->start($this->ravi);

        foreach ([[], ['cash_handed_over' => -1], ['cash_handed_over' => '10.555'], ['cash_handed_over' => 'ten']] as $data) {
            $this->postJson("/api/shifts/{$shift->id}/end", $data)->assertJsonValidationErrors('cash_handed_over');
        }
        $this->assertNull($shift->fresh()->ended_at);
    }

    public function test_someone_elses_shift_is_not_found_and_a_checked_one_is_final(): void
    {
        $shifts = app(ShiftService::class);
        $other = $shifts->start(User::factory()->attendant($this->lot)->create());
        $this->postJson("/api/shifts/{$other->id}/end", ['cash_handed_over' => 0])->assertNotFound();
        $this->assertNull(Shift::find($other->id)->ended_at);

        $mine = $shifts->start($this->ravi);
        $shifts->check($shifts->end($mine, $this->ravi), $this->admin, 0);
        $this->postJson("/api/shifts/{$mine->id}/end", ['cash_handed_over' => 20])->assertJsonValidationErrors('cash_handed_over');
    }
}
