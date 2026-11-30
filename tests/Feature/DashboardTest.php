<?php

namespace Tests\Feature;

use Tests\TestCase;

class DashboardTest extends TestCase
{
    public function test_root_redirects_to_dashboard(): void
    {
        $this->get('/')->assertRedirect('/dashboard');
    }

    public function test_dashboard_renders_with_layout_and_navigation(): void
    {
        $this->get('/dashboard')
            ->assertOk()
            ->assertSee("Today's schedule")
            ->assertSee('Appointments')
            ->assertSee('Checked in');
    }
}
