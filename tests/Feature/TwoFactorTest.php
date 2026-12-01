<?php

namespace Tests\Feature;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\User;
use App\Services\TwoFactorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Inertia\Testing\AssertableInertia as Assert;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/** Two-step verification: optional for everyone, a code from an authenticator app after the password. */
class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private function clinicUserWithTwoFactor(): User
    {
        $user = $this->signInToClinic(Organization::factory()->create());
        $user->forceFill(User::factory()->withTwoFactor()->raw())->save();
        Auth::logout();

        return $user;
    }

    private function codeFor(User $user): string
    {
        return (new Google2FA)->getCurrentOtp($user->mfa_secret);
    }

    public function test_the_password_alone_is_not_enough(): void
    {
        $user = $this->clinicUserWithTwoFactor();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/two-factor-challenge');
        $this->assertGuest();

        $this->get('/two-factor-challenge')
            ->assertInertia(fn (Assert $page) => $page->component('auth/TwoFactorChallenge')->where('trustDays', TwoFactorService::TRUST_DAYS));
    }

    public function test_the_right_code_signs_in_and_cannot_be_used_twice(): void
    {
        $user = $this->clinicUserWithTwoFactor();
        $code = $this->codeFor($user);

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->post('/two-factor-challenge', ['code' => $code])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);

        $this->post('/logout');
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->post('/two-factor-challenge', ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_wrong_codes_are_audited_and_paused_after_five(): void
    {
        $user = $this->clinicUserWithTwoFactor();
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        foreach (range(1, 5) as $attempt) {
            $this->post('/two-factor-challenge', ['code' => '000000']);
        }

        $this->post('/two-factor-challenge', ['code' => $this->codeFor($user)])
            ->assertSessionHasErrors(['code' => 'Too many wrong codes. Try again in 5 minutes.']);
        $this->assertGuest();
        $this->assertSame(5, AuditLog::where('action', AuditAction::MfaFailed)->where('subject_id', $user->id)->count());
    }

    public function test_a_recovery_code_works_once(): void
    {
        $user = $this->clinicUserWithTwoFactor();
        [$code] = app(TwoFactorService::class)->newRecoveryCodes($user);

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->post('/two-factor-challenge', ['recovery_code' => strtolower($code)])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->assertCount(7, $user->fresh()->mfa_recovery_codes);
        $this->assertSame(1, AuditLog::where('action', AuditAction::RecoveryCodeUsed)->count());

        $this->post('/logout');
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->post('/two-factor-challenge', ['recovery_code' => $code])->assertSessionHasErrors('recovery_code');
        $this->assertGuest();
    }

    public function test_a_trusted_device_skips_the_code_until_the_key_changes(): void
    {
        $user = $this->clinicUserWithTwoFactor();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $trusted = $this->post('/two-factor-challenge', ['code' => $this->codeFor($user), 'trust' => true])
            ->getCookie(TwoFactorService::TRUST_COOKIE)->getValue();
        $this->post('/logout');

        $this->withCookie(TwoFactorService::TRUST_COOKIE, $trusted)
            ->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/dashboard');
        $this->post('/logout');

        $user->forceFill(['mfa_secret' => (new Google2FA)->generateSecretKey(32)])->save();
        $this->withCookie(TwoFactorService::TRUST_COOKIE, $trusted)
            ->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/two-factor-challenge');
    }

    public function test_the_code_screen_needs_the_password_first_and_waits_five_minutes(): void
    {
        $this->get('/two-factor-challenge')->assertRedirect('/login');

        $user = $this->clinicUserWithTwoFactor();
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->travel(6)->minutes();
        $this->post('/two-factor-challenge', ['code' => $this->codeFor($user)])->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_turning_it_on_needs_a_working_code_and_shows_recovery_codes_once(): void
    {
        $user = $this->signInToClinic();

        $this->post('/account/two-factor')->assertRedirect();
        $page = $this->get('/account/security')->assertInertia(fn (Assert $page) => $page
            ->component('account/Security')
            ->where('twoFactor.enabled', false)
            ->has('setup.qr')
            ->has('setup.key'));
        $secret = str_replace(' ', '', $page->inertiaProps('setup.key'));

        $this->put('/account/two-factor', ['code' => '123456'])->assertSessionHasErrors('code');
        $this->assertFalse($user->fresh()->hasTwoFactor());

        $this->put('/account/two-factor', ['code' => (new Google2FA)->getCurrentOtp($secret)])->assertSessionHasNoErrors();
        $this->assertTrue($user->fresh()->hasTwoFactor());
        $this->assertSame(1, AuditLog::where('action', AuditAction::MfaEnabled)->count());

        $this->get('/account/security')->assertInertia(fn (Assert $page) => $page->where('twoFactor.enabled', true)->has('recoveryCodes', 8));
        $this->get('/account/security')->assertInertia(fn (Assert $page) => $page->where('recoveryCodes', null));
    }

    public function test_turning_it_off_needs_the_password(): void
    {
        $user = $this->signInToClinic();
        $user->forceFill(User::factory()->withTwoFactor()->raw())->save();

        $this->delete('/account/two-factor', ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->assertTrue($user->fresh()->hasTwoFactor());

        $this->delete('/account/two-factor', ['password' => 'password'])->assertSessionHasNoErrors();
        $this->assertFalse($user->fresh()->hasTwoFactor());
        $this->assertSame(1, AuditLog::where('action', AuditAction::MfaDisabled)->count());
    }
}
