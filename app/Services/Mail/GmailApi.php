<?php

namespace App\Services\Mail;

use App\Models\ClinicEmailAccount;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * A clinic's Gmail, signed in with Google (services.google): the sign-in itself (OAuth with PKCE,
 * asking only to send email and to know the address), the access token kept fresh from the refresh
 * token, and sending a message as the mailbox. Vistora reads nothing in the mailbox.
 */
class GmailApi
{
    public const SEND_SCOPE = 'https://www.googleapis.com/auth/gmail.send';

    private const AUTHORIZE = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const TOKEN = 'https://oauth2.googleapis.com/token';

    private const REVOKE = 'https://oauth2.googleapis.com/revoke';

    private const SEND = 'https://gmail.googleapis.com/gmail/v1/users/me/messages/send';

    /** Gmail's 403s that mean "slow down", not "not allowed". */
    private const LIMITS = ['rateLimitExceeded', 'userRateLimitExceeded', 'dailyLimitExceeded', 'quotaExceeded'];

    /** Vistora has an OAuth client at Google: without one, clinics connect Gmail with an app password. */
    public static function isReady(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    public static function redirectUri(): string
    {
        return route('settings.email.google.callback');
    }

    /** Where the clinic signs in: Google's consent page, the address filled in when we know it. */
    public function authorizeUrl(string $state, string $verifier, ?string $address): string
    {
        return self::AUTHORIZE.'?'.http_build_query(array_filter([
            'client_id' => config('services.google.client_id'),
            'redirect_uri' => self::redirectUri(),
            'response_type' => 'code',
            'scope' => 'openid email '.self::SEND_SCOPE,
            'access_type' => 'offline',   // a refresh token: email keeps going after the hour
            'prompt' => 'consent',        // a new one every time, even for a mailbox that signed in before
            'login_hint' => $address,
            'state' => $state,
            'code_challenge' => self::challenge($verifier),
            'code_challenge_method' => 'S256',
        ]));
    }

    public static function challenge(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    /**
     * Google's answer to the sign-in: the mailbox's address and its tokens. Refused when the clinic
     * unticked "send email on your behalf" on the consent page.
     *
     * @return array{address: string, refresh_token: string, access_token: string, expires_at: CarbonInterface}
     *
     * @throws MailboxApiException
     */
    public function exchange(string $code, string $verifier): array
    {
        $tokens = $this->token(['grant_type' => 'authorization_code', 'code' => $code, 'code_verifier' => $verifier, 'redirect_uri' => self::redirectUri()]);
        if (! in_array(self::SEND_SCOPE, explode(' ', $tokens['scope'] ?? ''), true)) {
            throw new MailboxApiException('Google didn’t allow Vistora to send email. Sign in again and leave “Send email on your behalf” ticked.', 403);
        }
        $claims = json_decode(base64_decode(strtr(explode('.', $tokens['id_token'] ?? '')[1] ?? '', '-_', '+/')), true) ?: [];   // from Google itself, over TLS: its signature needn't be checked
        if (($claims['aud'] ?? null) !== config('services.google.client_id') || ! ($claims['email_verified'] ?? false) || blank($tokens['refresh_token'] ?? null)) {
            throw new MailboxApiException('Google’s answer was incomplete. Sign in again.', 400);
        }

        return ['address' => Str::lower($claims['email']), 'refresh_token' => $tokens['refresh_token'], 'access_token' => $tokens['access_token'], 'expires_at' => now()->addSeconds((int) $tokens['expires_in'])];
    }

    /**
     * A token that works for the next minute at least: the kept one, or a new one from the refresh
     * token (`$fresh`: always a new one, which is how a sign-in is checked). One refresh at a time.
     *
     * @throws MailboxApiException
     */
    public function accessToken(ClinicEmailAccount $account, bool $fresh = false): string
    {
        if (! $fresh && $account->access_token !== null && $account->access_token_expires_at?->isAfter(now()->addMinute())) {
            return $account->access_token;
        }

        return Cache::lock("mailbox-token:{$account->id}", 15)->block(15, function () use ($account, $fresh) {
            $account->refresh();   // another worker may have just done it
            if (! $fresh && $account->access_token_expires_at?->isAfter(now()->addMinute())) {
                return $account->access_token;
            }
            $tokens = $this->token(['grant_type' => 'refresh_token', 'refresh_token' => $account->secret]);
            $account->updateQuietly(['access_token' => $tokens['access_token'], 'access_token_expires_at' => now()->addSeconds((int) $tokens['expires_in'])]);   // bookkeeping, not a change anyone made

            return $tokens['access_token'];
        });
    }

    /**
     * @return string Gmail's id for the message
     *
     * @throws MailboxApiException
     */
    public function send(ClinicEmailAccount $account, string $mime): string
    {
        $response = $this->call(fn () => $this->http()->withToken($this->accessToken($account))->post(self::SEND, ['raw' => rtrim(strtr(base64_encode($mime), '+/', '-_'), '=')]));
        if ($response->status() === 401) {   // a token Google stopped taking early: once more with a new one
            $response = $this->call(fn () => $this->http()->withToken($this->accessToken($account, fresh: true))->post(self::SEND, ['raw' => rtrim(strtr(base64_encode($mime), '+/', '-_'), '=')]));
        }
        if ($response->failed()) {
            $reason = $response->json('error.errors.0.reason');
            throw new MailboxApiException('Gmail refused it: '.($response->json('error.message') ?? $response->status()), in_array($reason, self::LIMITS, true) ? 429 : $response->status());
        }

        return (string) $response->json('id');
    }

    /** Takes back the sign-in at Google, as far as Google answers: disconnecting never waits on it. */
    public function revoke(string $refreshToken): void
    {
        rescue(fn () => $this->http()->asForm()->post(self::REVOKE, ['token' => $refreshToken]), report: false);
    }

    /**
     * @param  array<string, string>  $fields
     * @return array<string, mixed>
     *
     * @throws MailboxApiException
     */
    private function token(array $fields): array
    {
        $response = $this->call(fn () => $this->http()->asForm()->post(self::TOKEN, [...$fields, 'client_id' => config('services.google.client_id'), 'client_secret' => config('services.google.client_secret')]));
        if ($response->failed()) {
            // invalid_grant: the clinic took back Vistora's access, changed its password, or the sign-in ran out
            throw $response->json('error') === 'invalid_grant'
                ? new MailboxApiException('Google took back Vistora’s sign-in to this mailbox (a changed password, or access removed). Sign in with Google again.', 401)
                : new MailboxApiException('Google didn’t take the sign-in: '.($response->json('error_description') ?? $response->status()), $response->serverError() ? 503 : 403);
        }

        $tokens = $response->json();
        if (! is_array($tokens) || blank($tokens['access_token'] ?? null)) {
            throw new MailboxApiException('Google’s answer was incomplete: try again in a few minutes.', 503);
        }

        return $tokens;
    }

    /** @param  \Closure(): Response  $request */
    private function call(\Closure $request): Response
    {
        try {
            return $request();
        } catch (ConnectionException $error) {
            throw new MailboxApiException('Couldn’t reach Google: '.$error->getMessage(), 0);
        }
    }

    private function http(): PendingRequest
    {
        return Http::acceptJson()->timeout((int) config('mailboxes.timeout'));
    }
}
