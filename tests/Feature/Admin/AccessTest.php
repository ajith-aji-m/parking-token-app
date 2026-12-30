<?php

namespace Tests\Feature\Admin;

use App\Models\Lot;
use App\Models\User;

class AccessTest extends AdminTestCase
{
    public function test_attendants_cannot_use_the_admin_web_app(): void
    {
        $attendant = User::factory()->attendant($this->lot)->create();

        $this->actingAs($attendant)->get('/branches')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_switched_off_admin_cannot_sign_in(): void
    {
        $this->admin->update(['active' => false]);

        $this->post('/login', ['email' => $this->admin->email, 'password' => 'password']);
        $this->assertGuest();
    }

    public function test_admin_cannot_open_another_organisations_branch(): void
    {
        $other = Lot::factory()->create();

        $this->actingAs($this->admin)->get("/branches/{$other->id}/edit")->assertNotFound();
        $this->actingAs($this->admin)->get("/rates?branch={$other->id}")->assertNotFound();
    }

    public function test_dashboard_shows_only_own_branches(): void
    {
        Lot::factory()->create(); // someone else's

        $this->actingAs($this->admin)->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('dashboard')->where('stats.branches', 1)->has('branches', 1));
    }
}
