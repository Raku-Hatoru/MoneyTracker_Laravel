<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_root_redirects_to_admin_dashboard_and_login_renders(): void
    {
        $response = $this->get('/');
        $response->assertRedirect(route('admin.dashboard'));

        $this->get(route('admin.login'))
            ->assertOk()
            ->assertSee('ADMIN ACCESS');
    }
}
