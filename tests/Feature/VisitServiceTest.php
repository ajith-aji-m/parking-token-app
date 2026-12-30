<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\VisitStatus;
use App\Events\LotActivity;
use App\Models\Lot;
use App\Models\RateRule;
use App\Models\User;
use App\Models\VehicleType;
use App\Services\VisitService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

class VisitServiceTest extends TestCase
{
    use RefreshDatabase;

    private Lot $lot;

    private User $attendant;

    private VehicleType $car;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([LotActivity::class]);
        $this->lot = Lot::factory()->create();
        $this->attendant = User::factory()->attendant($this->lot)->create();
        $this->car = VehicleType::factory()->create(['lot_id' => $this->lot->id, 'name' => 'Car']);
        RateRule::factory()->create(['vehicle_type_id' => $this->car->id]);
    }

    public function test_entry_then_exit_charges_by_the_rate_and_records_who(): void
    {
        $service = app(VisitService::class);
        $visit = $service->recordEntry($this->lot, $this->attendant, ['plate' => 'tn 09 ab 1234', 'vehicle_type_id' => $this->car->id, 'entry_at' => now()->subMinutes(200)]);

        $this->assertSame('TN09AB1234', $visit->plate);

        $visit = $service->recordExit($visit, $this->attendant, PaymentMethod::Cash);

        $this->assertSame(VisitStatus::Exited, $visit->status);
        $this->assertSame('50.00', $visit->fee);
        $this->assertSame($this->attendant->id, $visit->exit_user_id);
        $this->assertSame('cash', $visit->payments()->first()->method->value);
        Event::assertDispatched(LotActivity::class, 2);
    }

    public function test_entry_time_with_an_offset_is_stored_as_utc(): void
    {
        $visit = app(VisitService::class)->recordEntry($this->lot, $this->attendant, [
            'plate' => 'TN09AB4321', 'vehicle_type_id' => $this->car->id, 'entry_at' => '2026-12-30T10:00:00+05:30',
        ]);

        $this->assertSame('2026-12-30 04:30:00', $visit->fresh()->entry_at->utc()->format('Y-m-d H:i:s'));
    }

    public function test_same_uuid_is_only_saved_once(): void
    {
        $id = (string) Str::uuid();
        $service = app(VisitService::class);
        $service->recordEntry($this->lot, $this->attendant, ['id' => $id, 'plate' => 'KA01AA1111', 'vehicle_type_id' => $this->car->id]);
        $service->recordEntry($this->lot, $this->attendant, ['id' => $id, 'plate' => 'KA01AA1111', 'vehicle_type_id' => $this->car->id]);

        $this->assertSame(1, $this->lot->visits()->count());
    }

    public function test_re_entry_closes_the_forgotten_ticket_with_no_charge(): void
    {
        $service = app(VisitService::class);
        $old = $service->recordEntry($this->lot, $this->attendant, ['plate' => 'KL07CD5555', 'vehicle_type_id' => $this->car->id, 'entry_at' => now()->subDay()]);
        $new = $service->recordEntry($this->lot, $this->attendant, ['plate' => 'KL07CD5555', 'vehicle_type_id' => $this->car->id]);

        $old->refresh();
        $this->assertSame(VisitStatus::ClosedNoExit, $old->status);
        $this->assertSame('re-entry', $old->close_reason);
        $this->assertNull($old->fee);
        $this->assertSame(VisitStatus::Inside, $new->status);
        $this->assertDatabaseHas('audit_logs', ['visit_id' => $old->id, 'action' => 'visit.closed_no_exit']);
    }
}
