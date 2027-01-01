<?php

namespace Tests\Feature\Admin;

use App\Enums\PaymentMethod;
use App\Events\LotActivity;
use App\Models\Lot;
use App\Models\RateRule;
use App\Models\User;
use App\Models\VehicleType;
use App\Models\Visit;
use App\Services\VisitService;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

class VisitDetailTest extends AdminTestCase
{
    private User $ravi;

    private VisitService $visits;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([LotActivity::class]);
        $this->visits = app(VisitService::class);
        $this->ravi = User::factory()->attendant($this->lot)->create(['name' => 'Ravi']);
        $this->actingAs($this->admin);
    }

    private function enter(Lot $lot): Visit
    {
        $type = $lot->vehicleTypes()->first() ?? VehicleType::factory()->create(['lot_id' => $lot->id, 'name' => 'Car']);
        if (! $type->rateRules()->exists()) {
            RateRule::factory()->create(['vehicle_type_id' => $type->id]);
        }

        return $this->visits->recordEntry($lot, $this->ravi, ['plate' => 'TN09AB1234', 'vehicle_type_id' => $type->id, 'entry_at' => now()->subMinutes(200)]);
    }

    public function test_shows_times_attendants_fee_and_payment(): void
    {
        $visit = $this->enter($this->lot);
        $selvi = User::factory()->attendant($this->lot)->create(['name' => 'Selvi']);
        $this->visits->recordExit($visit, $selvi, PaymentMethod::Upi);

        $this->get("/visits/{$visit->id}")->assertOk()->assertInertia(fn ($page) => $page
            ->component('visits/show')
            ->where('branch.name', 'Central Station Lot')
            ->where('visit.plate', 'TN09AB1234')
            ->where('visit.vehicle_type', 'Car')
            ->where('visit.entry_user', 'Ravi')
            ->where('visit.exit_user', 'Selvi')
            ->where('visit.minutes', 200)
            ->where('visit.fee', '50.00')
            ->has('payments', 1)
            ->where('payments.0.method', 'upi')
            ->where('payments.0.amount', '50.00')
            ->where('payments.0.user', 'Selvi')
            ->has('audit', 0));
    }

    public function test_shows_the_audit_trail_of_this_visit_only(): void
    {
        $first = $this->enter($this->lot);
        $second = $this->enter($this->lot); // re-entry closes the first ticket

        $this->get("/visits/{$first->id}")->assertInertia(fn ($page) => $page
            ->where('visit.status', 'closed_no_exit')
            ->where('visit.close_reason', 're-entry')
            ->where('visit.closed_by', 'Ravi')
            ->has('audit', 1)
            ->where('audit.0.action', 'visit.closed_no_exit')
            ->where('audit.0.user', 'Ravi'));
        $this->get("/visits/{$second->id}")->assertInertia(fn ($page) => $page->has('audit', 0)->has('payments', 0));
    }

    public function test_other_organisations_and_unknown_visits_are_not_found(): void
    {
        $foreign = $this->enter(Lot::factory()->create());

        $this->get("/visits/{$foreign->id}")->assertNotFound();
        $this->get('/visits/'.Str::uuid())->assertNotFound();
        $this->get('/visits/not-a-uuid')->assertNotFound();
    }

    public function test_an_open_visit_shows_its_cost_so_far_without_saving_it(): void
    {
        $visit = $this->enter($this->lot);

        $this->get("/visits/{$visit->id}")->assertInertia(fn ($page) => $page
            ->where('costSoFar.minutes', 200)
            ->where('costSoFar.fee', 50)
            ->where('costSoFar.lines.1.label', '2 extra hours at ₹10'));
        $this->assertNull($visit->refresh()->fee);
        $this->assertDatabaseCount('payments', 0);

        $this->visits->recordExit($visit, $this->ravi, PaymentMethod::Cash);
        $this->get("/visits/{$visit->id}")->assertInertia(fn ($page) => $page->where('costSoFar', null));
    }
}
