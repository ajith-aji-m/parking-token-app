<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;

class BranchTest extends AdminTestCase
{
    public function test_admin_can_add_a_branch_with_default_vehicle_types(): void
    {
        $this->actingAs($this->admin)->post('/branches', [
            'name' => 'City Mall Parking', 'token_prefix' => 'B', 'open_ticket_hours' => 12, 'capacity' => 80,
            'upi_id' => 'mall@okaxis', 'auto_print' => true, 'active' => true,
        ])->assertRedirect('/branches');

        $lot = $this->admin->organisation->lots()->where('name', 'City Mall Parking')->firstOrFail();
        $this->assertSame(['Bike', 'Car', 'Auto', 'Heavy'], $lot->vehicleTypes()->pluck('name')->all());
        $this->assertTrue(AuditLog::where('action', 'branch.created')->exists());
    }

    public function test_branch_names_are_unique_per_organisation_and_upi_is_checked(): void
    {
        $this->actingAs($this->admin)->post('/branches', [
            'name' => 'Central Station Lot', 'token_prefix' => 'a', 'open_ticket_hours' => 12, 'upi_id' => 'not-a-upi',
        ])->assertSessionHasErrors(['name', 'token_prefix', 'upi_id']);
    }

    public function test_admin_can_edit_a_branch(): void
    {
        $this->actingAs($this->admin)->put("/branches/{$this->lot->id}", [
            'name' => 'Central Station North', 'token_prefix' => 'C', 'open_ticket_hours' => 8, 'active' => false,
        ])->assertRedirect('/branches');

        $this->lot->refresh();
        $this->assertSame('Central Station North', $this->lot->name);
        $this->assertFalse($this->lot->active);
    }

    public function test_branch_list_is_paginated_with_counts(): void
    {
        $this->actingAs($this->admin)->get('/branches')
            ->assertInertia(fn ($page) => $page->component('branches/index')->has('branches.data', 1)->where('branches.data.0.inside_count', 0));
    }
}
