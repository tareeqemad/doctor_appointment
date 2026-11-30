<?php

namespace Tests\Feature;

use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Organization::factory()->create();
    }

    public function test_root_redirects_to_dashboard(): void
    {
        $this->get('/')->assertRedirect('/dashboard');
    }

    public function test_dashboard_renders_with_layout_and_navigation(): void
    {
        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('Appointments')                    // sidebar (Blade shell)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->has('stats', 4)
                ->where('appointments.1.status.label', 'Checked in'));
    }
}
