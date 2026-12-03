<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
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
        $user = $this->signInToClinic($organization);
        $user->update(['email' => 'nurse@clinic.test']);
        Auth::logout();

        $this->post('/login', ['email' => '  Nurse@Clinic.TEST ', 'password' => 'password'])
            ->assertRedirect('/dashboard');

        $this->get('/dashboard')
            ->assertOk()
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

    public function test_forgot_password_emails_a_link_without_revealing_whether_the_account_exists(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $known = $this->from('/forgot-password')->post('/forgot-password', ['email' => $user->email]);
        $unknown = $this->from('/forgot-password')->post('/forgot-password', ['email' => 'nobody@clinic.test']);

        $known->assertRedirect('/forgot-password')->assertSessionHasNoErrors();
        $unknown->assertRedirect('/forgot-password')->assertSessionHasNoErrors();

        Notification::assertSentTo($user, ResetPassword::class);
        Notification::assertCount(1);
    }

    public function test_the_emailed_link_sets_a_strong_new_password(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);
        $reset = fn (string $password) => $this->post('/reset-password', [
            'token' => $token, 'email' => $user->email, 'password' => $password, 'password_confirmation' => $password,
        ]);

        $reset('short')->assertSessionHasErrors('password');
        $reset('Correct-Horse-42')->assertRedirect('/login');

        $this->assertTrue(Hash::check('Correct-Horse-42', $user->fresh()->password));
    }

    public function test_a_password_set_from_the_emailed_link_is_never_asked_for_again(): void
    {
        $user = $this->signInToClinic();
        $user->forceFill(['password' => 'Handed-Over-2026', 'is_password_temporary' => true])->save();
        Auth::logout();

        $this->post('/reset-password', [
            'token' => Password::createToken($user), 'email' => $user->email, 'password' => 'Only-Mine-2026x', 'password_confirmation' => 'Only-Mine-2026x',
        ])->assertRedirect('/login');

        $this->assertFalse($user->fresh()->is_password_temporary);
        $this->post('/login', ['email' => $user->email, 'password' => 'Only-Mine-2026x'])->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertOk();
    }
}
