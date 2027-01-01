<?php

namespace Tests\Feature\Admin;

use App\Enums\PaymentMethod;
use App\Events\LotActivity;
use App\Models\Lot;
use App\Models\RateRule;
use App\Models\User;
use App\Models\VehicleType;
use App\Services\VisitService;
use Illuminate\Support\Facades\Event;

class VehicleTypeTest extends AdminTestCase
{
    private VehicleType $bike;

    private VehicleType $car;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bike = VehicleType::factory()->create(['lot_id' => $this->lot->id, 'name' => 'Bike', 'sort_order' => 0]);
        $this->car = VehicleType::factory()->create(['lot_id' => $this->lot->id, 'name' => 'Car', 'sort_order' => 1]);
        $this->actingAs($this->admin);
    }

    public function test_admin_can_rename_a_type(): void
    {
        $this->patch("/vehicle-types/{$this->car->id}/name", ['name' => 'Car / SUV'])->assertSessionHasNoErrors();

        $this->assertSame('Car / SUV', $this->car->refresh()->name);
        $this->assertDatabaseHas('audit_logs', ['action' => 'vehicle_type.renamed', 'old_value' => 'Car', 'new_value' => 'Car / SUV']);
    }

    public function test_a_name_must_be_unique_in_the_branch(): void
    {
        $this->patch("/vehicle-types/{$this->car->id}/name", ['name' => 'Bike'])->assertSessionHasErrors('name');
        $this->patch("/vehicle-types/{$this->car->id}/name", ['name' => 'Car'])->assertSessionHasNoErrors();

        $elsewhere = VehicleType::factory()->create(['name' => 'Van']);
        $this->patch("/vehicle-types/{$this->car->id}/name", ['name' => $elsewhere->name])->assertSessionHasNoErrors();
    }

    public function test_admin_can_reorder_types(): void
    {
        $this->put("/branches/{$this->lot->id}/vehicle-types/order", ['order' => [$this->car->id, $this->bike->id]])->assertSessionHasNoErrors();

        $this->assertSame(['Car', 'Bike'], $this->lot->vehicleTypes()->pluck('name')->all());
        $this->assertDatabaseHas('audit_logs', ['action' => 'vehicle_type.reordered', 'subject_id' => $this->lot->id]);
    }

    public function test_an_order_must_list_exactly_the_branchs_types(): void
    {
        $foreign = VehicleType::factory()->create();

        foreach ([[$this->car->id], [$this->car->id, $this->bike->id, $foreign->id]] as $order) {
            $this->put("/branches/{$this->lot->id}/vehicle-types/order", ['order' => $order])->assertSessionHasErrors('order');
        }
        $this->assertSame(['Bike', 'Car'], $this->lot->vehicleTypes()->pluck('name')->all());
    }

    public function test_a_switched_off_type_leaves_the_gate_but_its_visits_still_exit_at_its_rate(): void
    {
        Event::fake([LotActivity::class]);
        RateRule::factory()->create(['vehicle_type_id' => $this->car->id]);
        $attendant = User::factory()->attendant($this->lot)->create();
        $visits = app(VisitService::class);
        $visit = $visits->recordEntry($this->lot, $attendant, ['plate' => 'TN09AB1234', 'vehicle_type_id' => $this->car->id, 'entry_at' => now()->subMinutes(200)]);

        $this->patch("/vehicle-types/{$this->car->id}/active", ['active' => false])->assertSessionHasNoErrors();

        $this->assertSame(['Bike'], $this->lot->vehicleTypes()->active()->pluck('name')->all());
        $this->assertDatabaseHas('audit_logs', ['action' => 'vehicle_type.disabled', 'subject_id' => $this->car->id]);
        $visit = $visits->recordExit($visit, $attendant, PaymentMethod::Cash);
        $this->assertSame('50.00', $visit->fee);
        $this->assertSame('Car', $visit->vehicleType->name);

        // The admin still sees it, and can bring it back.
        $this->get("/rates?branch={$this->lot->id}")->assertInertia(fn ($page) => $page->has('vehicleTypes', 2)->where('vehicleTypes.1.active', false));
        $this->patch("/vehicle-types/{$this->car->id}/active", ['active' => true]);
        $this->assertTrue($this->car->refresh()->active);
    }

    public function test_another_organisations_types_are_not_found(): void
    {
        $lot = Lot::factory()->create();
        $type = VehicleType::factory()->create(['lot_id' => $lot->id]);

        $this->patch("/vehicle-types/{$type->id}/name", ['name' => 'X'])->assertNotFound();
        $this->patch("/vehicle-types/{$type->id}/active", ['active' => false])->assertNotFound();
        $this->put("/branches/{$lot->id}/vehicle-types/order", ['order' => [$type->id]])->assertNotFound();
    }
}
