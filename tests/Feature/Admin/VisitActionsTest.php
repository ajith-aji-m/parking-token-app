<?php

namespace Tests\Feature\Admin;

use App\Enums\PaymentMethod;
use App\Events\LotActivity;
use App\Models\Lot;
use App\Models\User;
use App\Models\VehicleType;
use App\Models\Visit;
use App\Services\VisitService;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;

class VisitActionsTest extends AdminTestCase
{
    private User $ravi;

    private VisitService $visits;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([LotActivity::class]);
        $this->visits = app(VisitService::class);
        $this->ravi = User::factory()->attendant($this->lot)->create();
        $this->actingAs($this->admin);
    }

    private function enter(string $plate = 'TN09AB1234', ?Lot $lot = null): Visit
    {
        $lot ??= $this->lot;
        $type = $lot->vehicleTypes()->first() ?? VehicleType::factory()->create(['lot_id' => $lot->id]);

        return $this->visits->recordEntry($lot, $this->ravi, ['plate' => $plate, 'vehicle_type_id' => $type->id, 'entry_at' => now()->subHour()]);
    }

    public function test_admin_can_correct_a_plate(): void
    {
        $visit = $this->enter();

        $this->patch("/visits/{$visit->id}/plate", ['plate' => 'tn 09 ab 1284', 'reason' => 'Misread 8 as 3'])->assertSessionHasNoErrors();

        $this->assertSame('TN09AB1284', $visit->refresh()->plate);
        $this->assertDatabaseHas('audit_logs', [
            'visit_id' => $visit->id, 'action' => 'visit.plate_corrected', 'user_id' => $this->admin->id,
            'old_value' => 'TN09AB1234', 'new_value' => 'TN09AB1284', 'reason' => 'Misread 8 as 3',
        ]);
        Event::assertDispatched(LotActivity::class, fn ($e) => $e->type === 'corrected' && $e->plate === 'TN09AB1284');
    }

    public function test_a_plate_cannot_be_corrected_to_one_already_inside_the_branch(): void
    {
        $this->enter('TN01AA0001');
        $visit = $this->enter('TN01AA0002');

        $this->patch("/visits/{$visit->id}/plate", ['plate' => 'TN01AA0001', 'reason' => 'x'])->assertSessionHasErrors('plate');
        $this->patch("/visits/{$visit->id}/plate", ['plate' => '--', 'reason' => 'x'])->assertSessionHasErrors('plate');
        $this->assertSame('TN01AA0002', $visit->refresh()->plate);

        // Once it has left, its plate can match a vehicle that is inside.
        $this->visits->recordExit($visit, $this->ravi, PaymentMethod::Cash);
        $this->patch("/visits/{$visit->id}/plate", ['plate' => 'TN01AA0001', 'reason' => 'x'])->assertSessionHasNoErrors();
    }

    public static function endings(): array
    {
        return ['close' => ['close', 'closed_no_exit', 'visit.closed_no_exit'], 'cancel' => ['cancel', 'cancelled', 'visit.cancelled']];
    }

    #[DataProvider('endings')]
    public function test_admin_can_end_an_open_visit_without_a_charge(string $action, string $status, string $audit): void
    {
        $visit = $this->enter();

        $this->patch("/visits/{$visit->id}/{$action}", ['reason' => 'Left by the side gate'])->assertSessionHasNoErrors();

        $visit->refresh();
        $this->assertSame($status, $visit->status->value);
        $this->assertSame('Left by the side gate', $visit->close_reason);
        $this->assertSame($this->admin->id, $visit->closed_by_user_id);
        $this->assertNull($visit->fee);
        $this->assertSame(0, $visit->payments()->count());
        $this->assertDatabaseHas('audit_logs', ['visit_id' => $visit->id, 'action' => $audit, 'new_value' => $status, 'reason' => 'Left by the side gate']);
        $this->get("/visits/{$visit->id}")->assertInertia(fn ($page) => $page->where('audit.0.reason', 'Left by the side gate'));
    }

    #[DataProvider('endings')]
    public function test_a_visit_that_has_ended_cannot_be_ended_again(string $action): void
    {
        $visit = $this->enter();
        $this->visits->recordExit($visit, $this->ravi, PaymentMethod::Cash);

        $this->patch("/visits/{$visit->id}/{$action}", ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->assertSame('exited', $visit->refresh()->status->value);
    }

    public function test_every_action_needs_a_reason_and_an_own_visit(): void
    {
        $visit = $this->enter();
        $foreign = $this->enter('KA01AA0001', Lot::factory()->create());

        foreach (['plate', 'close', 'cancel'] as $action) {
            $this->patch("/visits/{$visit->id}/{$action}", ['plate' => 'TN01AA0009', 'reason' => '  '])->assertSessionHasErrors('reason');
            $this->patch("/visits/{$foreign->id}/{$action}", ['plate' => 'TN01AA0009', 'reason' => 'x'])->assertNotFound();
        }
        $this->assertDatabaseCount('audit_logs', 0);
    }
}
