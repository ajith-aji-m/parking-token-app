<?php

namespace Tests\Feature\Admin;

use App\Models\Lot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

abstract class AdminTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected Lot $lot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create();
        $this->lot = Lot::factory()->create(['organisation_id' => $this->admin->organisation_id, 'name' => 'Central Station Lot']);
    }
}
