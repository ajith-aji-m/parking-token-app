<?php

namespace Tests\Feature\Admin;

use App\Events\LotActivity;
use App\Models\Lot;
use App\Models\User;
use App\Models\VehicleType;
use App\Services\VisitService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;

class BranchAlertsTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([LotActivity::class]);
    }

    private function park(Lot $lot, int $count, ?Carbon $at = null): void
    {
        $type = VehicleType::factory()->create(['lot_id' => $lot->id, 'name' => fake()->unique()->word()]);
        $staff = User::factory()->attendant($lot)->create();
        for ($i = 0; $i < $count; $i++) {
            app(VisitService::class)->recordEntry($lot, $staff, [
                'plate' => 'TN'.fake()->unique()->numerify('##').'AB'.fake()->unique()->numerify('####'),
                'vehicle_type_id' => $type->id, 'entry_at' => $at ?? now(),
            ]);
        }
    }

    public function test_it_warns_from_ninety_percent_and_when_full(): void
    {
        $this->lot->update(['capacity' => 10]);
        $this->park($this->lot, 8);
        $this->actingAs($this->admin)->get('/dashboard')->assertInertia(fn ($page) => $page->has('alerts', 0));

        $this->park($this->lot, 1);
        $this->get('/dashboard')->assertInertia(fn ($page) => $page->has('alerts', 1)
            ->where('alerts.0.id', $this->lot->id)->where('alerts.0.inside', 9)
            ->where('alerts.0.nearly_full', true)->where('alerts.0.full', false)->where('alerts.0.long_stays', 0));

        $this->park($this->lot, 1);
        $this->get('/dashboard')->assertInertia(fn ($page) => $page->where('alerts.0.full', true));
    }

    public function test_it_warns_about_stays_past_each_branch_limit(): void
    {
        $this->freezeSecond();
        // No capacity set, so only the long stay can raise an alert.
        $this->lot->update(['capacity' => null, 'open_ticket_hours' => 12]);
        $patient = Lot::factory()->create(['organisation_id' => $this->admin->organisation_id, 'open_ticket_hours' => 24]);
        $this->park($this->lot, 1, now()->subHours(13));
        $this->park($this->lot, 1, now()->subHours(12));
        $this->park($patient, 1, now()->subHours(13));

        $this->actingAs($this->admin)->get('/dashboard')->assertInertia(fn ($page) => $page->has('alerts', 1)
            ->where('alerts.0.id', $this->lot->id)->where('alerts.0.nearly_full', false)->where('alerts.0.long_stays', 1));
    }

    public function test_alerts_follow_the_branch_filter_and_stay_in_the_organisation(): void
    {
        $second = Lot::factory()->create(['organisation_id' => $this->admin->organisation_id, 'capacity' => 1]);
        $foreign = Lot::factory()->create(['capacity' => 1]);
        $this->park($second, 1);
        $this->park($foreign, 1);

        $this->actingAs($this->admin)->get('/dashboard')
            ->assertInertia(fn ($page) => $page->has('alerts', 1)->where('alerts.0.id', $second->id));
        $this->get("/dashboard?branch={$this->lot->id}")->assertInertia(fn ($page) => $page->has('alerts', 0));
        $this->get("/dashboard?branch={$foreign->id}")
            ->assertInertia(fn ($page) => $page->has('alerts', 1)->where('alerts.0.id', $second->id));
    }
}
