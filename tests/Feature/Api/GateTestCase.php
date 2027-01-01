<?php

namespace Tests\Feature\Api;

use App\Events\LotActivity;
use App\Models\RateRule;
use App\Models\User;
use App\Models\VehicleType;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Admin\AdminTestCase;

/** An attendant signed in to the gate app at a branch with cars at ₹30 for 2 h, then ₹10 an hour. */
abstract class GateTestCase extends AdminTestCase
{
    protected User $ravi;

    protected VehicleType $car;

    protected RateRule $rule;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([LotActivity::class]);
        $this->car = VehicleType::factory()->create(['lot_id' => $this->lot->id, 'name' => 'Car']);
        $this->rule = RateRule::factory()->create(['vehicle_type_id' => $this->car->id]);
        $this->ravi = User::factory()->attendant($this->lot)->create(['name' => 'Ravi']);
        Sanctum::actingAs($this->ravi, ['gate']);
    }
}
