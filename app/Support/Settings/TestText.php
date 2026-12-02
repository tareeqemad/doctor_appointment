<?php

namespace App\Support\Settings;

use App\Actions\Identity\SendVerificationCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * A code texted to a phone a setting depends on, so it is saved only once the code came back: the
 * crisis alert number, the clinic's own texting. The code's hash waits in the session (never the
 * code) for ten minutes, for that phone; a clinic sends a few an hour at most.
 */
final class TestText
{
    public const PER_HOUR = 5;

    /**
     * A new code for this phone (`$purpose`: 'crisis-alert', 'texting'), for the caller to text.
     *
     * @throws ValidationException on `$field`, after the hour's tests
     */
    public static function issue(Request $request, string $purpose, string $phone, string $field): string
    {
        if (RateLimiter::tooManyAttempts($limit = "{$purpose}-test:".tenant_id(), self::PER_HOUR)) {
            throw ValidationException::withMessages([$field => 'Too many test texts. Try again in an hour.']);
        }
        RateLimiter::hit($limit, 3600);

        $code = str_pad((string) random_int(0, 10 ** SendVerificationCode::DIGITS - 1), SendVerificationCode::DIGITS, '0', STR_PAD_LEFT);
        $request->session()->put(self::key($purpose), ['phone' => $phone, 'hash' => SendVerificationCode::hash($code), 'expires_at' => now()->addMinutes(SendVerificationCode::VALID_MINUTES)->timestamp]);

        return $code;
    }

    /** The code typed is the one texted, in time (and to this phone, when one is given). */
    public static function proves(Request $request, string $purpose, ?string $code, ?string $phone = null): bool
    {
        $test = $request->session()->get(self::key($purpose));

        return $test !== null && $test['expires_at'] > now()->timestamp && ($phone === null || $test['phone'] === $phone)
            && hash_equals($test['hash'], SendVerificationCode::hash(trim((string) $code)));
    }

    /** The phone a test still waits on, or null. */
    public static function pendingFor(Request $request, string $purpose): ?string
    {
        $test = $request->session()->get(self::key($purpose));

        return $test && $test['expires_at'] > now()->timestamp ? $test['phone'] : null;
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
