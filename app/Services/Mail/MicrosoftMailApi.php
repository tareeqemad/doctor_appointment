<?php

namespace App\Services\Mail;

use App\Enums\MailboxSignIn;
use App\Models\OrganizationEmailAccount;

/**
 * A clinic's Microsoft 365 or Outlook.com mailbox, signed in with Microsoft (services.microsoft),
 * sending through Microsoft Graph. Any organization's account or a personal one ("common"); an
 * organization that keeps app approval to its admins approves Vistora once (adminConsentUrl).
 */
class MicrosoftMailApi extends OAuthMailbox
{
    public const SEND_SCOPE = 'https://graph.microsoft.com/Mail.Send';

    private const LOGIN = 'https://login.microsoftonline.com/common';

    private const GRAPH = 'https://graph.microsoft.com/v1.0';

    /** Graph's 403s about the mailbox itself: every message would fail alike. */
    private const ABOUT_THE_MAILBOX = ['ErrorAccessDenied', 'ErrorSendAsDenied', 'MailboxNotEnabledForRESTAPI', 'ErrorMailboxStoreUnavailable', 'ErrorQuotaExceeded'];

    public function signIn(): MailboxSignIn
    {
        return MailboxSignIn::Microsoft;
    }

    protected function authorizeEndpoint(): string
    {
        return self::LOGIN.'/oauth2/v2.0/authorize';
    }

    protected function tokenEndpoint(): string
    {
        return self::LOGIN.'/oauth2/v2.0/token';
    }

    protected function scopes(): array
    {
        return ['openid', 'offline_access', 'https://graph.microsoft.com/User.Read', self::SEND_SCOPE];
    }

    protected function sendScope(): string
    {
        return self::SEND_SCOPE;
    }

    protected function authorizeExtras(): array
    {
        return ['response_mode' => 'query', 'prompt' => 'select_account'];
    }

    protected function refreshExtras(): array
    {
        return ['scope' => implode(' ', $this->scopes())];
    }

    /** The address it sends as: the mailbox's own (its sign-in name can differ). */
    protected function addressOf(array $tokens): string
    {
        $me = $this->call(fn () => $this->http()->withToken($tokens['access_token'])->get(self::GRAPH.'/me', ['$select' => 'mail,userPrincipalName']));
        $address = $me->json('mail') ?? $me->json('userPrincipalName');
        if ($me->failed() || blank($address)) {
            throw new MailboxApiException('Microsoft didn’t say which mailbox this is. Sign in again.', 400);
        }

        return $address;
    }

    /** The page where an organization's admin approves Vistora for everyone in it, once. */
    public function adminConsentUrl(): string
    {
        return self::LOGIN.'/adminconsent?'.http_build_query(['client_id' => config('services.microsoft.client_id'), 'redirect_uri' => $this->redirectUri()]);
    }

    /** Graph takes the whole message as it is (MIME, in base64) and answers with nothing: the message keeps its own id. */
    public function send(OrganizationEmailAccount $account, string $mime): string
    {
        $response = $this->sendWith($account, fn ($http) => $http->withBody(base64_encode($mime), 'text/plain')->post(self::GRAPH.'/me/sendMail'));
        if ($response->failed()) {
            $code = $response->json('error.code');
            $status = match (true) {
                in_array($response->status(), [429, 503, 504], true) => 429,
                in_array($code, self::ABOUT_THE_MAILBOX, true) => 403,
                default => $response->status() === 403 ? 400 : $response->status(),
            };
            throw new MailboxApiException('Microsoft refused it: '.($response->json('error.message') ?? $response->status()), $status);
        }

        return '';
    }
}
