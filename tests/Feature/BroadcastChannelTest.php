<?php

namespace Tests\Feature;

use App\Models\Lot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BroadcastChannelTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admins_of_the_organisation_join_its_live_channel(): void
    {
        $admin = User::factory()->create();
        $lot = Lot::factory()->create(['organisation_id' => $admin->organisation_id]);
        $attendant = User::factory()->attendant($lot)->create();
        $outsider = User::factory()->create();

        $callback = fn (User $u) => app('Illuminate\Contracts\Broadcasting\Broadcaster')->getChannels()['organisation.{organisationId}']($u, $admin->organisation_id);

        $this->assertTrue($callback($admin));
        $this->assertFalse($callback($attendant));
        $this->assertFalse($callback($outsider));
    }
}
