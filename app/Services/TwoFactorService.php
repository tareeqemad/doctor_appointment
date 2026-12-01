<?php

namespace App\Services;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use Symfony\Component\HttpFoundation\Cookie as HttpCookie;

/**
 * Two-step verification with an authenticator app (TOTP, RFC 6238: a 6-digit code every 30 seconds).
 *
 *  - a code is accepted once: the time step it belongs to is remembered (mfa_last_used_step)
 *  - recovery codes are kept as SHA-256 hashes and each works once
 *  - "trust this device" is a signed cookie for 30 days; it is tied to the account's secret, so
 *    turning two-step verification off or setting it up again ends every trusted device
 */
class TwoFactorService
{
    public const TRUST_COOKIE = 'vistora_trusted_device';

    public const TRUST_DAYS = 30;

    /** How long the code screen waits after the password was right. */
    private const PENDING_MINUTES = 5;

    private const PENDING_KEY = 'auth.two_factor';

    private const SETUP_KEY = 'two_factor.setup_secret';

    private const RECOVERY_CODES = 8;

    /** Codes from one step before or after now are accepted too (a phone clock a little off). */
    private const WINDOW = 1;

    public function __construct(private Google2FA $google2fa) {}

    private function newSecret(): string
    {
        return $this->google2fa->generateSecretKey(32);
    }

    /** The QR code an authenticator app scans to add the account (an SVG). */
    public function qrCode(User $user, string $secret): string
    {
        $uri = $this->google2fa->getQRCodeUrl(config('app.name'), $user->email, $secret);

        return (new Writer(new ImageRenderer(new RendererStyle(192, 1), new SvgImageBackEnd)))->writeString($uri);
    }

    /** Setting up: a new key, kept in the (encrypted) session until the first code proves the app has it. */
    public function startSetup(Request $request): void
    {
        $request->session()->put(self::SETUP_KEY, $this->newSecret());
    }

    public function setupSecret(Request $request): ?string
    {
        return $request->session()->get(self::SETUP_KEY);
    }

    public function forgetSetup(Request $request): void
    {
        $request->session()->forget(self::SETUP_KEY);
    }

    /** Checks a code against a secret that isn't saved yet (while setting up). */
    public function matches(string $secret, string $code): bool
    {
        return $this->google2fa->verifyKey($secret, $code, self::WINDOW);
    }

    /** Checks a code at sign-in; the same code (or an older one) can't be used again. */
    public function verify(User $user, string $code): bool
    {
        $step = $this->google2fa->verifyKeyNewer($user->mfa_secret, $code, $user->mfa_last_used_step, self::WINDOW);

        if ($step === false) {
            return false;
        }

        $user->forceFill(['mfa_last_used_step' => $step === true ? $this->google2fa->getTimestamp() : $step])->save();

        return true;
    }

    /**
     * New recovery codes: saved as hashes, returned once in plain text for the person to keep.
     *
     * @return list<string>
     */
    public function newRecoveryCodes(User $user): array
    {
        $codes = collect(range(1, self::RECOVERY_CODES))
            ->map(fn () => Str::upper(Str::random(5).'-'.Str::random(5)))
            ->all();

        $user->forceFill(['mfa_recovery_codes' => array_map(fn (string $code) => hash('sha256', $code), $codes)])->save();

        return $codes;
    }

    /** Uses a recovery code: true (and the code is gone) when it was one of the unused ones. */
    public function useRecoveryCode(User $user, string $code): bool
    {
        $hash = hash('sha256', Str::upper(trim($code)));
        $left = collect($user->mfa_recovery_codes ?? []);

        if (! $left->contains($hash)) {
            return false;
        }

        $user->forceFill(['mfa_recovery_codes' => $left->reject(fn (string $saved) => hash_equals($saved, $hash))->values()->all()])->save();

        return true;
    }

    /** The password was right; remember who is signing in until the code is given. */
    public function awaitCode(Request $request, User $user, bool $remember): void
    {
        $request->session()->put(self::PENDING_KEY, [
            'user_id' => $user->id,
            'remember' => $remember,
            'until' => now()->addMinutes(self::PENDING_MINUTES)->getTimestamp(),
        ]);
    }

    /**
     * Who is waiting to give a code, while the wait hasn't run out.
     *
     * @return array{user: User, remember: bool}|null
     */
    public function pending(Request $request): ?array
    {
        $pending = $request->session()->get(self::PENDING_KEY);
        $user = $pending && $pending['until'] > now()->getTimestamp() ? User::find($pending['user_id']) : null;

        return $user?->hasTwoFactor() ? ['user' => $user, 'remember' => $pending['remember']] : null;
    }

    public function forgetPending(Request $request): void
    {
        $request->session()->forget(self::PENDING_KEY);
    }

    public function trustCookie(User $user): HttpCookie
    {
        $until = now()->addDays(self::TRUST_DAYS)->getTimestamp();

        return Cookie::make(self::TRUST_COOKIE, "{$user->id}|{$until}|{$this->signature($user, $until)}", self::TRUST_DAYS * 24 * 60);
    }

    public function trusts(Request $request, User $user): bool
    {
        [$id, $until, $signature] = array_pad(explode('|', (string) $request->cookie(self::TRUST_COOKIE)), 3, '');

        return (int) $id === $user->id
            && (int) $until > now()->getTimestamp()
            && hash_equals($this->signature($user, (int) $until), $signature);
    }

    private function signature(User $user, int $until): string
    {
        return hash_hmac('sha256', "{$user->id}|{$until}", config('app.key').'|'.$user->mfa_secret);
    }
}
