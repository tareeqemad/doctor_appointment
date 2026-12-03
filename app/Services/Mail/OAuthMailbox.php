<?php

namespace App\Services\Mail;

use App\Enums\MailboxSignIn;
use App\Models\OrganizationEmailAccount;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * A clinic's mailbox it signs in to with its provider (Google, Microsoft) rather than a password: the
 * sign-in (OAuth with PKCE, asking only to send email and to know the address), the access token kept
 * fresh from the refresh token, and sending a whole message as the mailbox. Vistora reads nothing in
 * it. Each provider says where, and how its answers read.
 */
abstract class OAuthMailbox
{
    /** The sign-in it is, and its keys in config/services.php. */
    abstract public function signIn(): MailboxSignIn;

    abstract protected function authorizeEndpoint(): string;

    abstract protected function tokenEndpoint(): string;

    /** @return list<string> what Vistora asks for: sending, the address, and staying signed in */
    abstract protected function scopes(): array;

    /** The scope without which nothing can be sent: the clinic may untick it on the consent page. */
    abstract protected function sendScope(): string;

    /**
     * The mailbox's own address, from the sign-in's tokens.
     *
     * @param  array<string, mixed>  $tokens
     *
     * @throws MailboxApiException
     */
    abstract protected function addressOf(array $tokens): string;

    /**
     * @return string the provider's id for the message (or the message's own)
     *
     * @throws MailboxApiException
     */
    abstract public function send(OrganizationEmailAccount $account, string $mime): string;

    /** Takes back the sign-in at the provider, where it can be: disconnecting never waits on it. */
    public function revoke(string $refreshToken): void {}

    /** @return array<string, string> more to put on the consent page's address */
    protected function authorizeExtras(): array
    {
        return [];
    }

    /** @return array<string, string> more to send when refreshing the token */
    protected function refreshExtras(): array
    {
        return [];
    }

    public static function for(MailboxSignIn $signIn): self
    {
        return app(match ($signIn) {
            MailboxSignIn::Google => GmailApi::class,
            MailboxSignIn::Microsoft => MicrosoftMailApi::class,
            MailboxSignIn::Password => throw new \LogicException('A password sign-in goes to the mail server, not an API.'),
        });
    }

    public function name(): string
    {
        return ucfirst($this->signIn()->value);
    }

    /** Vistora has an OAuth client at the provider: without one, clinics connect with an app password (where there is one). */
    public function isReady(): bool
    {
        return filled($this->config('client_id')) && filled($this->config('client_secret'));
    }

    public function redirectUri(): string
    {
        return route('settings.email.sign-in.callback', $this->signIn()->value);
    }

    /** Where the clinic signs in: the provider's consent page, the address filled in when we know it. */
    public function authorizeUrl(string $state, string $verifier, ?string $address): string
    {
        return $this->authorizeEndpoint().'?'.http_build_query(array_filter([
            'client_id' => $this->config('client_id'),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => implode(' ', $this->scopes()),
            'login_hint' => $address,
            'state' => $state,
            'code_challenge' => self::challenge($verifier),
            'code_challenge_method' => 'S256',
            ...$this->authorizeExtras(),
        ]));
    }

    public static function challenge(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    /**
     * The provider's answer to the sign-in: the mailbox's address and its tokens. Refused when the
     * clinic unticked sending on the consent page.
     *
     * @return array{address: string, refresh_token: string, access_token: string, expires_at: CarbonInterface}
     *
     * @throws MailboxApiException
     */
    public function exchange(string $code, string $verifier): array
    {
        $tokens = $this->token(['grant_type' => 'authorization_code', 'code' => $code, 'code_verifier' => $verifier, 'redirect_uri' => $this->redirectUri()]);
        $granted = array_map(fn (string $scope) => mb_strtolower(Str::afterLast($scope, '/')), explode(' ', $tokens['scope'] ?? ''));   // in full or short ("Mail.Send"), as each provider says it
        if (! in_array(mb_strtolower(Str::afterLast($this->sendScope(), '/')), $granted, true)) {
            throw new MailboxApiException("{$this->name()} didn’t allow Vistora to send email. Sign in again and allow sending email on your behalf.", 403);
        }
        if (blank($tokens['refresh_token'] ?? null)) {
            throw new MailboxApiException("{$this->name()}’s answer was incomplete. Sign in again.", 400);
        }

        return ['address' => mb_strtolower($this->addressOf($tokens)), 'refresh_token' => $tokens['refresh_token'], 'access_token' => $tokens['access_token'], 'expires_at' => now()->addSeconds((int) $tokens['expires_in'])];
    }

    /**
     * A token that works for the next minute at least: the kept one, or a new one from the refresh
     * token (`$fresh`: always a new one, which is how a sign-in is checked). One refresh at a time; a
     * provider that hands out a new refresh token with it (Microsoft) has that one kept.
     *
     * @throws MailboxApiException
     */
    public function accessToken(OrganizationEmailAccount $account, bool $fresh = false): string
    {
        if (! $fresh && $account->access_token !== null && $account->access_token_expires_at?->isAfter(now()->addMinute())) {
            return $account->access_token;
        }

        return Cache::lock("mailbox-token:{$account->id}", 15)->block(15, function () use ($account, $fresh) {
            $account->refresh();   // another worker may have just done it
            if (! $fresh && $account->access_token_expires_at?->isAfter(now()->addMinute())) {
                return $account->access_token;
            }
            $tokens = $this->token(['grant_type' => 'refresh_token', 'refresh_token' => $account->secret, ...$this->refreshExtras()]);
            $account->updateQuietly(array_filter([   // bookkeeping, not a change anyone made
                'access_token' => $tokens['access_token'],
                'access_token_expires_at' => now()->addSeconds((int) $tokens['expires_in']),
                'secret' => $tokens['refresh_token'] ?? null,
            ]));

            return $tokens['access_token'];
        });
    }

    /**
     * Sends with a token that works, once more with a new one if the provider stopped taking it early.
     *
     * @param  Closure(PendingRequest): Response  $request
     *
     * @throws MailboxApiException
     */
    protected function sendWith(OrganizationEmailAccount $account, Closure $request): Response
    {
        $response = $this->call(fn () => $request($this->http()->withToken($this->accessToken($account))));
        if ($response->status() === 401) {
            $response = $this->call(fn () => $request($this->http()->withToken($this->accessToken($account, fresh: true))));
        }

        return $response;
    }

    /**
     * @param  array<string, string>  $fields
     * @return array<string, mixed>
     *
     * @throws MailboxApiException
     */
    protected function token(array $fields): array
    {
        $response = $this->call(fn () => $this->http()->asForm()->post($this->tokenEndpoint(), [...$fields, 'client_id' => $this->config('client_id'), 'client_secret' => $this->config('client_secret')]));
        if ($response->failed()) {
            // invalid_grant: the clinic took back Vistora's access, changed its password, or the sign-in ran out
            throw in_array($response->json('error'), ['invalid_grant', 'interaction_required', 'consent_required'], true)
                ? new MailboxApiException("{$this->name()} took back Vistora’s sign-in to this mailbox (a changed password, or access removed). Sign in with {$this->name()} again.", 401)
                : new MailboxApiException("{$this->name()} didn’t take the sign-in: ".($response->json('error_description') ?? $response->status()), $response->serverError() ? 503 : 403);
        }
        $tokens = $response->json();
        if (! is_array($tokens) || blank($tokens['access_token'] ?? null)) {
            throw new MailboxApiException("{$this->name()}’s answer was incomplete: try again in a few minutes.", 503);
        }

        return $tokens;
    }

    /** @param  Closure(): Response  $request */
    protected function call(Closure $request): Response
    {
        try {
            return $request();
        } catch (ConnectionException $error) {
            throw new MailboxApiException("Couldn’t reach {$this->name()}: {$error->getMessage()}", 0);
        }
    }

    protected function http(): PendingRequest
    {
        return Http::acceptJson()->timeout((int) config('mailboxes.timeout'));
    }

    /** The claims of an ID token the provider handed over directly, over TLS: its signature needn't be checked. */
    protected function claims(?string $idToken): array
    {
        $claims = json_decode(base64_decode(strtr(explode('.', (string) $idToken)[1] ?? '', '-_', '+/')), true) ?: [];

        return ($claims['aud'] ?? null) === $this->config('client_id') ? $claims : [];
    }

    private function config(string $key): ?string
    {
        return config("services.{$this->signIn()->value}.{$key}");
    }
}
