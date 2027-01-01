<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Models\Lot;
use App\Models\RateRule;
use App\Models\User;
use App\Models\VehicleType;
use App\Services\VisitService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        $this->actingAs($user = User::factory()->create());

        $this->get('/dashboard')->assertOk();
    }

    public function test_today_starts_at_midnight_in_each_branch_time_zone(): void
    {
        // 1:00 AM on the 11th in India, 8:30 PM on the 10th in London.
        $this->travelTo('2027-01-10 19:30:00');
        $admin = User::factory()->create();
        $park = function (string $timezone, string ...$exits) use ($admin) {
            $lot = Lot::factory()->create(['organisation_id' => $admin->organisation_id, 'timezone' => $timezone]);
            $type = VehicleType::factory()->create(['lot_id' => $lot->id]);
            RateRule::factory()->create(['vehicle_type_id' => $type->id]);
            $staff = User::factory()->attendant($lot)->create(['name' => 'Same Name']);
            foreach ($exits as $i => $at) {
                $visit = app(VisitService::class)->recordEntry($lot, $staff, ['plate' => "TN0{$i}", 'vehicle_type_id' => $type->id, 'entry_at' => Carbon::parse($at)->subMinutes(10)]);
                app(VisitService::class)->recordExit($visit, $staff, PaymentMethod::Cash, Carbon::parse($at)); // ₹30
            }

            return $lot;
        };
        $india = $park('Asia/Kolkata', '2027-01-10 18:00:00', '2027-01-10 19:00:00'); // 11:30 PM yesterday, 12:30 AM today
        $park('Europe/London', '2027-01-10 18:00:00');

        $this->actingAs($admin)->get("/dashboard?branch={$india->id}")
            ->assertInertia(fn ($page) => $page->where('stats.cash', 30)->where('stats.todayEntries', 1));
        $this->get('/dashboard')->assertInertia(fn ($page) => $page->where('stats.cash', 60)->where('stats.todayEntries', 2)
            ->has('byAttendant', 2)); // two people who share a name stay apart
    }
}
