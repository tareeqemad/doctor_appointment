<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_renders_without_the_app_shell_even_with_no_clinic(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertDontSee('Appointments')
            ->assertInertia(fn (Assert $page) => $page->component('auth/Login'));
    }

    public function test_staff_of_one_clinic_sign_in_and_land_in_that_clinic(): void
    {
        $organization = Organization::factory()->create();
        Organization::factory()->create();
        $user = User::factory()->create(['email' => 'nurse@clinic.test']);
        $user->organizations()->attach($organization, ['is_active' => true]);

        $this->post('/login', ['email' => '  Nurse@Clinic.TEST ', 'password' => 'password'])
            ->assertRedirect('/dashboard')
            ->assertSessionHas('organization_id', $organization->id);

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_wrong_password_is_rejected_without_saying_which_field_was_wrong(): void
    {
        $user = User::factory()->create();

        $this->from('/login')
            ->post('/login', ['email' => $user->email, 'password' => 'wrong'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['email' => 'These credentials do not match our records.']);

        $this->assertGuest();
    }

    public function test_sign_in_is_locked_after_five_failed_attempts(): void
    {
        $user = User::factory()->create();

        foreach (range(1, 5) as $attempt) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong']);
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_sign_out_ends_the_session(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/logout')
            ->assertRedirect('/login');

        $this->assertGuest();
    }
}
