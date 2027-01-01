<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Events\LotActivity;
use App\Models\Lot;
use App\Models\RateRule;
use App\Models\Shift;
use App\Models\User;
use App\Models\VehicleType;
use App\Services\ShiftService;
use App\Services\VisitService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ShiftServiceTest extends TestCase
{
    use RefreshDatabase;

    private Lot $lot;

    private User $ravi;

    private ShiftService $shifts;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([LotActivity::class]);
        $this->lot = Lot::factory()->create();
        $this->ravi = User::factory()->attendant($this->lot)->create();
        $this->shifts = app(ShiftService::class);
    }

    private function collect(PaymentMethod $method): void
    {
        $car = $this->lot->vehicleTypes()->first() ?? VehicleType::factory()->create(['lot_id' => $this->lot->id]);
        $car->rateRules()->exists() || RateRule::factory()->create(['vehicle_type_id' => $car->id]);
        $visits = app(VisitService::class);
        $visit = $visits->recordEntry($this->lot, $this->ravi, ['plate' => 'TN09AB1234', 'vehicle_type_id' => $car->id, 'entry_at' => now()->subHour()]);
        $visits->recordExit($visit, $this->ravi, $method); // ₹30
    }

    public function test_starting_twice_keeps_one_shift(): void
    {
        $shift = $this->shifts->start($this->ravi);

        $this->assertSame($this->lot->id, $shift->lot_id);
        $this->assertSame($shift->id, $this->shifts->start($this->ravi)->id);
        $this->assertDatabaseCount('shifts', 1);
        $this->assertDatabaseHas('audit_logs', ['action' => 'shift.started', 'subject_id' => $shift->id, 'user_id' => $this->ravi->id]);
    }

    public function test_the_database_refuses_a_second_open_shift(): void
    {
        $this->shifts->start($this->ravi);

        $this->expectException(UniqueConstraintViolationException::class);
        DB::transaction(fn () => Shift::create(['user_id' => $this->ravi->id, 'lot_id' => $this->lot->id, 'started_at' => now()]));
    }

    public function test_cannot_start_when_switched_off_or_with_a_shift_at_another_branch(): void
    {
        $off = User::factory()->attendant($this->lot)->create(['active' => false]);
        $this->assertThrows(fn () => $this->shifts->start($off), ValidationException::class);

        $this->shifts->start($this->ravi);
        $this->ravi->update(['lot_id' => Lot::factory()->create()->id]);
        $this->assertThrows(fn () => $this->shifts->start($this->ravi), ValidationException::class);
    }

    public function test_a_full_shift_totals_its_payments_and_shows_the_difference(): void
    {
        $this->collect(PaymentMethod::Cash); // before the shift: not counted
        $shift = $this->shifts->start($this->ravi);
        $this->collect(PaymentMethod::Cash);
        $this->collect(PaymentMethod::Cash);
        $this->collect(PaymentMethod::Upi);

        $shift = $this->shifts->end($shift, $this->ravi);
        $this->assertSame('60.00', $shift->cash_expected);
        $this->assertSame('30.00', $shift->upi_total);
        $this->assertNull($shift->difference);

        $shift = $this->shifts->recordCash($shift, $this->ravi, '55.50');
        $this->assertSame('55.50', $shift->cash_handed_over);
        $this->assertSame('-4.50', $shift->refresh()->difference);

        // Corrected, and the old figure is in the audit log.
        $this->assertSame('0.00', $this->shifts->recordCash($shift, $this->ravi, 60)->refresh()->difference);
        $this->assertDatabaseHas('audit_logs', ['action' => 'shift.cash_recorded', 'old_value' => '55.50', 'new_value' => '60.00']);

        // After it has ended, a new shift can start.
        $this->assertNotSame($shift->id, $this->shifts->start($this->ravi)->id);
    }

    public function test_cash_needs_an_ended_unchecked_shift(): void
    {
        $shift = $this->shifts->start($this->ravi);
        $this->assertThrows(fn () => $this->shifts->recordCash($shift, $this->ravi, 10), ValidationException::class);

        $shift = $this->shifts->end($shift, $this->ravi);
        $shift->update(['checked_at' => now()]);
        $this->assertThrows(fn () => $this->shifts->recordCash($shift, $this->ravi, 10), ValidationException::class);
        $this->assertNull($shift->refresh()->cash_handed_over);
    }
}
