<?php

namespace Tests\Feature;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Tests\TestCase;

/** What protects the sign-in beyond the password (docs/DATABASE.md, the audit trail; SECURITY in LoginRequest). */
class SignInSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_one_device_trying_many_accounts_is_paused(): void
    {
        $user = User::factory()->create();

        foreach (range(1, 20) as $n) {
            $this->post('/login', ['email' => "guess{$n}@clinic.test", 'password' => 'Clinic2026!']);
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'Too many sign-in attempts. Try again in 10 minutes.']);
        $this->assertGuest();
    }

    public function test_failed_sign_ins_and_lock_outs_are_in_the_audit_trail(): void
    {
        $user = User::factory()->create();

        foreach (range(1, 6) as $attempt) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong']);
        }

        $failed = AuditLog::where('action', AuditAction::LoginFailed)->get();
        $this->assertCount(5, $failed);
        $this->assertNull($failed->first()->user_id);                  // nobody is signed in yet
        $this->assertSame($user->id, $failed->first()->subject_id);    // the account that was tried
        $this->assertSame(['email' => $user->email], $failed->first()->changes);
        $this->assertSame(1, AuditLog::where('action', AuditAction::Lockout)->count());
    }

    public function test_a_password_from_a_known_data_breach_is_refused(): void
    {
        $breached = 'Summer-Clinic-2024';
        $this->breachedPasswords = [$breached];
        $user = User::factory()->create();

        $this->post('/reset-password', [
            'token' => Password::createToken($user), 'email' => $user->email,
            'password' => $breached, 'password_confirmation' => $breached,
        ])->assertSessionHasErrors('password');
    }

    public function test_pages_tell_the_browser_how_to_protect_them(): void
    {
        $response = $this->get('/login');

        $response->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

        $policy = $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("frame-ancestors 'none'", $policy);
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-([^']+)'/", $policy);
        preg_match("/'nonce-([^']+)'/", $policy, $nonce);
        $this->assertTrue(Str::contains($response->getContent(), 'nonce="'.$nonce[1].'"'), 'The inline theme script carries the nonce.');
    }
}
