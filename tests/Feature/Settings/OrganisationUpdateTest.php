<?php

namespace Tests\Feature\Settings;

use App\Models\AuditLog;
use App\Models\Organisation;
use App\Models\User;
use Tests\Feature\Admin\AdminTestCase;

class OrganisationUpdateTest extends AdminTestCase
{
    public function test_business_settings_page_shows_own_organisation(): void
    {
        $this->admin->organisation->update(['name' => 'Sri Murugan Parking', 'phone' => '9876543210']);

        $this->actingAs($this->admin)->get('/settings/business')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('settings/business')
                ->where('organisation.name', 'Sri Murugan Parking')
                ->where('organisation.phone', '9876543210'));
    }

    public function test_admin_can_edit_business_name_and_phone(): void
    {
        $this->actingAs($this->admin)->patch('/settings/business', [
            'name' => '  Central Parking Co  ',
            'phone' => '+91 98765-43210',
        ])->assertSessionHasNoErrors()->assertRedirect('/settings/business');

        $org = $this->admin->organisation->fresh();
        $this->assertSame('Central Parking Co', $org->name);
        $this->assertSame('+919876543210', $org->phone);
        $this->assertSame(2, AuditLog::where('action', 'organisation.updated')->where('subject_id', $org->id)->count());
    }

    public function test_phone_can_be_cleared(): void
    {
        $this->admin->organisation->update(['phone' => '9876543210']);

        $this->actingAs($this->admin)->patch('/settings/business', ['name' => $this->admin->organisation->name, 'phone' => ''])
            ->assertSessionHasNoErrors();

        $this->assertNull($this->admin->organisation->fresh()->phone);
    }

    public function test_name_is_required_and_phone_is_checked(): void
    {
        $this->actingAs($this->admin)->patch('/settings/business', ['name' => '', 'phone' => 'call me'])
            ->assertSessionHasErrors(['name', 'phone']);
    }

    public function test_only_own_organisation_changes(): void
    {
        $other = Organisation::factory()->create(['name' => 'Other Parking']);

        $this->actingAs($this->admin)->patch('/settings/business', ['name' => 'Mine', 'organisation_id' => $other->id]);

        $this->assertSame('Other Parking', $other->fresh()->name);
        $this->assertSame('Mine', $this->admin->organisation->fresh()->name);
    }

    public function test_attendants_cannot_open_business_settings(): void
    {
        $attendant = User::factory()->attendant($this->lot)->create();

        $this->actingAs($attendant)->get('/settings/business')->assertRedirect('/login');
    }
}
