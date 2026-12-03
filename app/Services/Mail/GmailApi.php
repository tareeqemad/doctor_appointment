<?php

namespace App\Services\Mail;

use App\Enums\MailboxSignIn;
use App\Models\OrganizationEmailAccount;

/** A clinic's Gmail (Google Workspace or a Gmail account), signed in with Google (services.google). */
class GmailApi extends OAuthMailbox
{
    public const SEND_SCOPE = 'https://www.googleapis.com/auth/gmail.send';

    private const SEND = 'https://gmail.googleapis.com/gmail/v1/users/me/messages/send';

    /** Gmail's 403s that mean "slow down", not "not allowed". */
    private const LIMITS = ['rateLimitExceeded', 'userRateLimitExceeded', 'dailyLimitExceeded', 'quotaExceeded'];

    public function signIn(): MailboxSignIn
    {
        return MailboxSignIn::Google;
    }

    protected function authorizeEndpoint(): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth';
    }

    protected function tokenEndpoint(): string
    {
        return 'https://oauth2.googleapis.com/token';
    }

    protected function scopes(): array
    {
        return ['openid', 'email', self::SEND_SCOPE];
    }

    protected function sendScope(): string
    {
        return self::SEND_SCOPE;
    }

    protected function authorizeExtras(): array
    {
        return [
            'access_type' => 'offline',   // a refresh token: email keeps going after the hour
            'prompt' => 'consent',        // a new one every time, even for a mailbox that signed in before
        ];
    }

    protected function addressOf(array $tokens): string
    {
        $claims = $this->claims($tokens['id_token'] ?? null);
        if (! ($claims['email_verified'] ?? false) || blank($claims['email'] ?? null)) {
            throw new MailboxApiException('Google’s answer was incomplete. Sign in again.', 400);
        }

        return $claims['email'];
    }

    public function send(OrganizationEmailAccount $account, string $mime): string
    {
        $raw = rtrim(strtr(base64_encode($mime), '+/', '-_'), '=');
        $response = $this->sendWith($account, fn ($http) => $http->post(self::SEND, ['raw' => $raw]));
        if ($response->failed()) {
            $reason = $response->json('error.errors.0.reason');
            throw new MailboxApiException('Gmail refused it: '.($response->json('error.message') ?? $response->status()), in_array($reason, self::LIMITS, true) ? 429 : $response->status());
        }

        return (string) $response->json('id');
    }

    public function revoke(string $refreshToken): void
    {
        rescue(fn () => $this->http()->asForm()->post('https://oauth2.googleapis.com/revoke', ['token' => $refreshToken]), report: false);
    }
}
