<?php

namespace Tests\Feature\Admin;

use App\Enums\PaymentMethod;
use App\Events\LotActivity;
use App\Models\AttendantSession;
use App\Models\Lot;
use App\Models\RateRule;
use App\Models\User;
use App\Models\VehicleType;
use App\Services\VisitService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

class BranchDetailTest extends AdminTestCase
{
    private User $ravi;

    private User $kumar;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([LotActivity::class]);

        foreach (['Bike', 'Car', 'Auto', 'Heavy'] as $i => $name) {
            $type = VehicleType::factory()->create(['lot_id' => $this->lot->id, 'name' => $name, 'sort_order' => $i]);
            RateRule::factory()->create(['vehicle_type_id' => $type->id]);
        }
        $this->ravi = User::factory()->attendant($this->lot)->create(['name' => 'Ravi']);
        $this->kumar = User::factory()->attendant($this->lot)->create(['name' => 'Kumar']);
        User::factory()->attendant($this->lot)->create(['name' => 'Selvi', 'active' => false]);

        AttendantSession::create(['user_id' => $this->ravi->id, 'lot_id' => $this->lot->id, 'login_at' => now()->subHour()]);

        $car = $this->lot->vehicleTypes()->where('name', 'Car')->first();
        $visits = app(VisitService::class);
        // Ravi: one car out today for ₹50 cash. Kumar: one car out by UPI for ₹30.
        $visits->recordExit($visits->recordEntry($this->lot, $this->ravi, ['plate' => 'TN09AB1234', 'vehicle_type_id' => $car->id, 'entry_at' => now()->subMinutes(200)]), $this->ravi, PaymentMethod::Cash);
        $visits->recordExit($visits->recordEntry($this->lot, $this->kumar, ['plate' => 'TN09CD5678', 'vehicle_type_id' => $car->id, 'entry_at' => now()->subMinutes(60)]), $this->kumar, PaymentMethod::Upi);
        // Still inside: one fresh, one past the 12 hour long-stay limit.
        $visits->recordEntry($this->lot, $this->ravi, ['plate' => 'TN10EF1111', 'vehicle_type_id' => $car->id, 'entry_at' => now()->subMinutes(10)]);
        $visits->recordEntry($this->lot, $this->ravi, ['plate' => 'TN10GH2222', 'vehicle_type_id' => $car->id, 'entry_at' => now()->subHours(13)]);
    }

    public function test_branch_detail_shows_today_attendants_and_rates(): void
    {
        $this->actingAs($this->admin)->get("/branches/{$this->lot->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('branches/show')
                ->where('branch.name', 'Central Station Lot')
                ->where('stats.inside', 2)
                ->where('stats.longStays', 1)
                ->where('stats.exits', 2)
                ->where('stats.cash', 50)
                ->where('stats.upi', 30)
                ->has('attendants', 3)
                ->where('attendants.0.name', 'Kumar')
                ->where('attendants.0.collected_today', 30)
                ->where('attendants.0.signed_in', false)
                ->where('attendants.1.name', 'Ravi')
                ->where('attendants.1.collected_today', 50)
                ->where('attendants.1.signed_in', true)
                ->where('attendants.2.active', false)
                ->has('vehicleTypes', 4)
                ->where('vehicleTypes.1.name', 'Car')
                ->has('vehicleTypes.1.current_rate_rule')
                ->has('vehicleTypes.1.preview', 5));
    }

    public function test_today_starts_at_midnight_in_the_branch_time_zone(): void
    {
        // 1:00 AM in India is still the previous day in UTC.
        $this->travelTo(now('Asia/Kolkata')->addDay()->setTime(1, 0));
        $lot = Lot::factory()->create(['organisation_id' => $this->admin->organisation_id, 'timezone' => 'Asia/Kolkata']);
        $bike = VehicleType::factory()->create(['lot_id' => $lot->id, 'name' => 'Bike']);
        $visits = app(VisitService::class);
        $visits->recordEntry($lot, $this->ravi, ['plate' => 'TN01AA0001', 'vehicle_type_id' => $bike->id, 'entry_at' => now('Asia/Kolkata')->setTime(0, 30)]);
        $visits->recordEntry($lot, $this->ravi, ['plate' => 'TN01AA0002', 'vehicle_type_id' => $bike->id, 'entry_at' => now('Asia/Kolkata')->subDay()->setTime(23, 30)]);

        $this->actingAs($this->admin)->get("/branches/{$lot->id}")
            ->assertInertia(fn ($page) => $page->where('stats.entries', 1)->where('stats.inside', 2));
    }

    public function test_branch_detail_loads_in_at_most_six_queries(): void
    {
        // More attendants and vehicle types must not add queries.
        User::factory()->count(5)->attendant($this->lot)->create();
        $admin = User::findOrFail($this->admin->id);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($admin)->get("/branches/{$this->lot->id}")->assertOk();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(6, $queries, "Branch detail ran {$queries} queries.");
    }

    public function test_another_organisations_branch_is_not_found(): void
    {
        $other = Lot::factory()->create();

        $this->actingAs($this->admin)->get("/branches/{$other->id}")->assertNotFound();
    }
}
