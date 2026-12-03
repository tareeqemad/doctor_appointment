<?php

namespace Tests\Feature;

use App\Enums\AuditAction;
use App\Http\Controllers\Auth\ScreenLockController;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ScreenLockTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['session.lock_after' => 30]);
    }

    public function test_a_locked_screen_opens_nothing_in_the_app_until_the_password(): void
    {
        $this->signInToClinic();
        $this->post('/locked')->assertNoContent();

        $this->get('/patients')->assertRedirect('/locked');
        $this->post('/still-here', [], ['X-Inertia' => 'true'])->assertStatus(409)->assertHeader('X-Inertia-Location', route('screen.locked'));
        $this->postJson('/still-here')->assertStatus(423);
        $this->get('/locked')->assertOk()->assertInertia(fn (Assert $page) => $page->component('auth/Locked'));

        $this->postJson('/locked/unlock', ['password' => 'password'])
            ->assertOk()
            ->assertJson(['to' => url('/patients'), 'signedOut' => false]);

        $this->get('/dashboard')->assertOk();
        $this->assertSame(1, AuditLog::withoutGlobalScopes()->where('action', AuditAction::SessionLocked)->count());
        $this->assertSame(1, AuditLog::withoutGlobalScopes()->where('action', AuditAction::SessionUnlocked)->count());
    }

    public function test_a_session_left_idle_locks_on_the_server_even_without_the_browser(): void
    {
        $this->signInToClinic();
        $this->get('/dashboard')->assertOk();

        $this->travel(config('session.lock_after') - 1)->minutes();
        $this->get('/dashboard')->assertOk();

        $this->travel(config('session.lock_after'))->minutes();
        $this->get('/dashboard')->assertRedirect('/locked');
    }

    public function test_a_page_refreshing_itself_does_not_keep_the_screen_open(): void
    {
        $this->signInToClinic();
        $this->get('/dashboard')->assertOk();

        $this->travel(config('session.lock_after') - 1)->minutes();
        $this->get('/dashboard', [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()),
            'X-Inertia-Partial-Data' => 'waiting',
            'X-Inertia-Partial-Component' => 'Dashboard',
        ])->assertOk();

        $this->travel(2)->minutes();
        $this->get('/dashboard')->assertRedirect('/locked');
    }

    public function test_wrong_passwords_say_how_many_tries_are_left_then_sign_out(): void
    {
        $user = $this->signInToClinic();
        $this->post('/locked');

        foreach (range(1, ScreenLockController::MAX_TRIES - 1) as $try) {
            $this->postJson('/locked/unlock', ['password' => 'wrong'])->assertJsonValidationErrors('password');
        }
        $this->assertAuthenticatedAs($user);

        $this->postJson('/locked/unlock', ['password' => 'wrong'])->assertOk()->assertJson(['to' => route('login'), 'signedOut' => true]);

        $this->assertGuest();
        $this->get('/login')->assertInertia(fn (Assert $page) => $page->where('signedOut', 'tries'));
        $this->assertSame(1, AuditLog::withoutGlobalScopes()->where('action', AuditAction::Lockout)->count());
    }

    public function test_keep_me_signed_in_waits_while_the_screen_is_locked(): void
    {
        $user = $this->signInToClinic();
        $rememberCookie = Auth::guard('web')->getRecallerName();
        $remembered = $user->id.'|token|hash';

        $this->withCookie($rememberCookie, $remembered)->post('/locked')->assertCookieExpired($rememberCookie);

        $this->postJson('/locked/unlock', ['password' => 'password'])->assertCookie($rememberCookie, $remembered);
    }

    public function test_signing_out_says_goodbye_on_the_sign_in_page_and_is_audited(): void
    {
        $this->signInToClinic();

        $this->post('/logout')->assertRedirect('/login');

        $this->assertGuest();
        $this->get('/login')->assertInertia(fn (Assert $page) => $page->component('auth/Login')->where('signedOut', 'you'));
        $this->assertSame(1, AuditLog::withoutGlobalScopes()->where('action', AuditAction::Logout)->count());
    }

    public function test_signing_out_from_inside_the_app_loads_the_sign_in_page_whole(): void
    {
        $this->signInToClinic();

        $this->post('/logout', [], ['X-Inertia' => 'true'])->assertStatus(409)->assertHeader('X-Inertia-Location', route('login'));
        $this->assertGuest();
    }
}
