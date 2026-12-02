<?php

namespace App\Support\Settings;

use App\Actions\Identity\SendVerificationCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * A code sent to a phone or email address a setting depends on, so it is saved only once the code came
 * back: the crisis alert number, the clinic's own texting, the clinic's own email. The code's hash
 * waits in the session (never the code) for ten minutes, for that phone or address; a clinic sends a
 * few an hour at most.
 */
final class TestCode
{
    public const PER_HOUR = 5;

    /**
     * A new code for this phone or address (`$purpose`: 'crisis-alert', 'texting', 'email'), for the caller to send.
     *
     * @throws ValidationException on `$field`, after the hour's tests
     */
    public static function issue(Request $request, string $purpose, string $to, string $field): string
    {
        if (RateLimiter::tooManyAttempts($limit = "{$purpose}-test:".tenant_id(), self::PER_HOUR)) {
            throw ValidationException::withMessages([$field => 'Too many test texts. Try again in an hour.']);
        }
        RateLimiter::hit($limit, 3600);

        $code = str_pad((string) random_int(0, 10 ** SendVerificationCode::DIGITS - 1), SendVerificationCode::DIGITS, '0', STR_PAD_LEFT);
        $request->session()->put(self::key($purpose), ['to' => $to, 'hash' => SendVerificationCode::hash($code), 'expires_at' => now()->addMinutes(SendVerificationCode::VALID_MINUTES)->timestamp]);

        return $code;
    }

    /** The code typed is the one sent, in time (and to this phone or address, when one is given). */
    public static function proves(Request $request, string $purpose, ?string $code, ?string $to = null): bool
    {
        $test = $request->session()->get(self::key($purpose));

        return $test !== null && $test['expires_at'] > now()->timestamp && ($to === null || $test['to'] === $to)
            && hash_equals($test['hash'], SendVerificationCode::hash(trim((string) $code)));
    }

    /** The phone or address a test still waits on, or null. */
    public static function pendingFor(Request $request, string $purpose): ?string
    {
        $test = $request->session()->get(self::key($purpose));

        return $test && $test['expires_at'] > now()->timestamp ? $test['to'] : null;
    }

    public static function forget(Request $request, string $purpose): void
    {
        $request->session()->forget(self::key($purpose));
    }

    private static function key(string $purpose): string
    {
        return "settings.test_text.{$purpose}";
    }
}
