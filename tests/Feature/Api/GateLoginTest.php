<?php

namespace Tests\Feature\Api;

use App\Models\Lot;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Admin\AdminTestCase;

class GateLoginTest extends AdminTestCase
{
    private User $ravi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ravi = User::factory()->attendant($this->lot)->create(['name' => 'Ravi', 'phone' => '9876543210']);
    }

    private function login(array $data = [], string $ip = '10.0.0.1'): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/login', [...['phone' => '9876543210', 'pin' => '1234', 'device_id' => 'phone-1'], ...$data]);
    }

    /** Each call is a new request from the phone, so forget who the last one was. */
    private function asPhone(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_an_attendant_signs_in_and_out(): void
    {
        $token = $this->login()->assertCreated()
            ->assertJsonPath('attendant.name', 'Ravi')->assertJsonPath('attendant.lot_id', $this->lot->id)
            ->assertJsonMissingPath('attendant.pin_hash')->json('token');
        $this->assertDatabaseHas('attendant_sessions', ['user_id' => $this->ravi->id, 'lot_id' => $this->lot->id, 'device_id' => 'phone-1', 'logout_at' => null]);

        $this->asPhone($token)->postJson('/api/logout')->assertNoContent();
        $this->assertSame(0, $this->ravi->attendantSessions()->whereNull('logout_at')->count());
        $this->asPhone($token)->postJson('/api/logout')->assertUnauthorized();
    }

    public function test_signing_in_again_replaces_only_the_same_phone(): void
    {
        $first = $this->login()->json('token');
        $other = $this->login(['device_id' => 'phone-2'])->json('token');
        $second = $this->login()->json('token');

        $this->assertSame(2, $this->ravi->attendantSessions()->whereNull('logout_at')->count());
        $this->asPhone($first)->postJson('/api/logout')->assertUnauthorized();
        $this->asPhone($second)->postJson('/api/logout')->assertNoContent();
        $this->asPhone($other)->postJson('/api/logout')->assertNoContent();
    }

    public function test_wrong_details_and_switched_off_attendants_are_refused(): void
    {
        $unknown = $this->login(['phone' => '9000000000'])->assertUnprocessable()->json();
        $this->assertSame($unknown, $this->login(['pin' => '9999'])->assertUnprocessable()->json());
        $this->login(['pin' => '12'])->assertJsonValidationErrors('pin');
        $this->login(['device_id' => null])->assertJsonValidationErrors('device_id');

        $this->admin->forceFill(['phone' => '9111111111', 'pin_hash' => Hash::make('1234')])->save();
        $this->login(['phone' => '9111111111'])->assertUnprocessable();

        $this->ravi->update(['active' => false]);
        $this->login()->assertForbidden();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_wrong_pins_are_limited_per_network_and_per_day(): void
    {
        foreach (range(1, 5) as $i) {
            $this->login(['pin' => '9999'])->assertUnprocessable();
        }
        $this->login()->assertTooManyRequests()->assertHeader('Retry-After');
        $this->login(ip: '10.0.0.2')->assertCreated();

        // Changing network for every guess still runs into the daily limit.
        foreach (range(1, 30) as $i) {
            $this->login(['pin' => '9999'], "10.0.1.{$i}")->assertUnprocessable();
        }
        $this->login(ip: '10.0.2.1')->assertTooManyRequests();

        // A new PIN from the admin opens it again.
        $this->actingAs($this->admin)->put("/attendants/{$this->ravi->id}", ['name' => 'Ravi', 'phone' => '9876543210', 'lot_id' => $this->lot->id, 'pin' => '4321'])->assertRedirect();
        $this->login(['pin' => '4321'], '10.0.2.2')->assertCreated();
    }

    public function test_switching_off_moving_or_a_new_pin_signs_the_phone_out(): void
    {
        $second = Lot::factory()->create(['organisation_id' => $this->admin->organisation_id]);
        $details = ['name' => 'Ravi K', 'phone' => '9876543210', 'lot_id' => $this->lot->id];
        $url = "/attendants/{$this->ravi->id}";

        $this->login();
        $this->actingAs($this->admin)->put($url, $details)->assertRedirect();
        $this->assertSame(1, $this->ravi->tokens()->count(), 'a new name keeps them signed in');

        $changes = [
            fn () => $this->put($url, [...$details, 'pin' => '1234']),
            fn () => $this->put($url, [...$details, 'lot_id' => $second->id]),
            fn () => $this->patch("{$url}/toggle"),
        ];
        foreach ($changes as $change) {
            $this->login()->assertCreated();
            $this->actingAs($this->admin);
            $change()->assertRedirect();
            $this->assertSame(0, $this->ravi->tokens()->count());
            $this->assertSame(0, $this->ravi->attendantSessions()->whereNull('logout_at')->count());
        }
    }

    public function test_the_token_joins_only_its_own_branch_channel(): void
    {
        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'k', 'broadcasting.connections.reverb.secret' => 's', 'broadcasting.connections.reverb.app_id' => '1']);
        require base_path('routes/channels.php');
        $second = Lot::factory()->create(['organisation_id' => $this->admin->organisation_id]);
        $join = fn (Lot $lot) => ['socket_id' => '1.1', 'channel_name' => "presence-branch.{$lot->id}"];

        $this->postJson('/api/broadcasting/auth', $join($this->lot))->assertUnauthorized();

        $token = $this->login()->json('token');
        $this->asPhone($token)->postJson('/api/broadcasting/auth', $join($this->lot))->assertOk()->assertJsonStructure(['auth', 'channel_data']);
        $this->asPhone($token)->postJson('/api/broadcasting/auth', $join($second))->assertForbidden();

        $this->ravi->update(['active' => false]);
        $this->asPhone($token)->postJson('/api/broadcasting/auth', $join($this->lot))->assertForbidden();
    }
}
