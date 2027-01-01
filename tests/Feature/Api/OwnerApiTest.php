<?php

namespace Tests\Feature\Api;

use App\Enums\PaymentMethod;
use App\Models\Lot;
use App\Models\User;
use App\Services\ShiftService;
use App\Services\VisitService;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

class OwnerApiTest extends GateTestCase
{
    private function asOwner(): void
    {
        Sanctum::actingAs($this->admin, ['owner']);
    }

    public function test_an_admin_signs_in_and_an_attendant_or_wrong_password_does_not(): void
    {
        $this->app['auth']->forgetGuards();
        $login = fn (array $data = []) => $this->postJson('/api/owner/login', [...['email' => $this->admin->email, 'password' => 'password', 'device_id' => 'p1'], ...$data]);

        $token = $login()->assertCreated()->assertJsonPath('owner.id', $this->admin->id)->assertJsonPath('branches.0.id', $this->lot->id)
            ->assertJsonMissingPath('owner.password')->json('token');
        $login()->assertCreated();
        $this->assertSame(1, $this->admin->tokens()->count());
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/owner/today')->assertUnauthorized(); // replaced by the second sign-in

        $this->ravi->forceFill(['email' => 'ravi@example.com', 'password' => Hash::make('password')])->save();
        $login(['email' => 'ravi@example.com'])->assertUnprocessable();

        foreach (range(1, 5) as $i) {
            $login(['password' => 'nope'])->assertUnprocessable();
        }
        $login()->assertTooManyRequests();
    }

    public function test_changing_the_password_signs_the_app_out(): void
    {
        $this->admin->createToken('p1', ['owner']);
        $this->actingAs($this->admin, 'web')->put('/settings/password', ['current_password' => 'password', 'password' => 'new-Passw0rd!', 'password_confirmation' => 'new-Passw0rd!'])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->admin->tokens()->count());
    }

    public function test_attendants_cannot_open_owner_screens_or_the_other_way_round(): void
    {
        $this->getJson('/api/owner/today')->assertForbidden();
        $this->patchJson("/api/owner/attendants/{$this->ravi->id}", ['active' => false])->assertForbidden();

        $this->asOwner();
        $this->getJson('/api/config')->assertForbidden();
        $this->admin->update(['active' => false]);
        $this->getJson('/api/owner/today')->assertForbidden();
    }

    public function test_today_inside_and_history(): void
    {
        $visits = app(VisitService::class);
        $this->travelTo('2027-01-10 06:00:00');
        $out = $visits->recordEntry($this->lot, $this->ravi, ['plate' => 'TN01', 'vehicle_type_id' => $this->car->id, 'entry_at' => now()->subHour()]);
        $visits->recordExit($out, $this->ravi, PaymentMethod::Upi);
        $visits->recordEntry($this->lot, $this->ravi, ['plate' => 'TN02', 'vehicle_type_id' => $this->car->id, 'entry_at' => now()->subHours(13)]);
        $second = Lot::factory()->create(['organisation_id' => $this->admin->organisation_id]);
        $foreign = Lot::factory()->create();
        $this->asOwner();

        $this->getJson('/api/owner/today')->assertOk()
            ->assertJsonPath('stats.upi', 30)->assertJsonPath('stats.inside', 1)->assertJsonPath('stats.todayEntries', 1)
            ->assertJsonPath('byAttendant.0.name', 'Ravi')->assertJsonPath('alerts.0.long_stays', 1)->assertJsonCount(2, 'recent');
        $this->getJson("/api/owner/today?branch={$second->id}")->assertJsonPath('stats.inside', 0);

        $this->getJson('/api/owner/inside')->assertOk()->assertJsonPath('visits.data.0.plate', 'TN02')->assertJsonPath('longStays', 1);

        $this->getJson('/api/owner/history?status=exited')->assertOk()->assertJsonPath('visits.total', 1)->assertJsonPath('visits.data.0.plate', 'TN01')->assertJsonPath('recentOnly', true);
        $this->getJson('/api/owner/history?from=2027-01-02&to=2027-01-01')->assertUnprocessable();

        foreach (['today', 'inside', 'history'] as $page) {
            $this->getJson("/api/owner/{$page}?branch={$foreign->id}")->assertNotFound();
        }
    }

    public function test_staff_are_listed_and_switched_on_and_off(): void
    {
        $foreign = User::factory()->attendant(Lot::factory()->create())->create();
        app(ShiftService::class)->start($this->ravi);
        $this->asOwner();
        $url = "/api/owner/attendants/{$this->ravi->id}";

        $this->getJson('/api/owner/attendants')->assertOk()->assertJsonPath('attendants.total', 1)
            ->assertJsonPath('attendants.data.0.name', 'Ravi')->assertJsonPath('attendants.data.0.lot.name', 'Central Station Lot')
            ->assertJsonMissingPath('attendants.data.0.pin_hash');

        $this->patchJson($url, ['active' => false])->assertJsonValidationErrors('shift');
        foreach ([1, 2] as $try) {
            $this->patchJson($url, ['active' => false, 'end_shift' => true])->assertOk()->assertJsonPath('attendant.active', false)
                ->assertJsonPath('cash_to_hand_over', $try === 1 ? '0.00' : null);
        }
        $this->patchJson($url, ['active' => true])->assertOk()->assertJsonPath('attendant.active', true);
        $this->patchJson($url, [])->assertJsonValidationErrors('active');

        $this->patchJson("/api/owner/attendants/{$foreign->id}", ['active' => false])->assertNotFound();
        $this->patchJson("/api/owner/attendants/{$this->admin->id}", ['active' => false])->assertNotFound();
    }
}
