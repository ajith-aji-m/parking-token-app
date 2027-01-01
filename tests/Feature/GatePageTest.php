<?php

namespace Tests\Feature;

use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Admin\AdminTestCase;

class GatePageTest extends AdminTestCase
{
    public function test_the_attendants_page_opens_without_an_admin_sign_in(): void
    {
        $this->get('/gate')->assertOk()->assertInertia(fn (Assert $page) => $page->component('gate')->where('auth.user', null))
            ->assertHeader('Cross-Origin-Embedder-Policy', 'credentialless');
        $this->actingAs($this->admin)->get('/gate')->assertOk();
    }
}
