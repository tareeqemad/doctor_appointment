<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Email\CheckEmail;
use App\Enums\Channel;
use App\Enums\ConnectionStatus;
use App\Enums\Direction;
use App\Enums\MailboxSignIn;
use App\Enums\MessageStatus;
use App\Enums\SmtpSecurity;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ChooseMailboxAddressRequest;
use App\Http\Requests\Settings\ConnectMailboxRequest;
use App\Http\Requests\Settings\SendEmailTestRequest;
use App\Http\Requests\Settings\TurnOnEmailRequest;
use App\Mail\MailboxTest;
use App\Models\Organization;
use App\Models\OrganizationEmailAccount;
use App\Models\OrganizationSettings;
use App\Models\PatientMessage;
use App\Services\Mail\ClinicMailbox;
use App\Services\Mail\MailboxApiException;
use App\Services\Mail\MailboxError;
use App\Services\Mail\MailboxProviders;
use App\Services\Mail\MailboxTransports;
use App\Services\Mail\MicrosoftMailApi;
use App\Services\Mail\OAuthMailbox;
use App\Support\Settings\TestCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Settings → Email: the clinic's own mailbox, which its emails to clients go from. Set up in steps:
 * the address (its provider found from the domain), its password and server (filled in for the
 * provider, and kept only once the server takes the sign-in), a test email and the BAA, on. Then
 * watched: on, or paused with why. Until it's on, emails go from Vistora.
 */
class EmailController extends Controller
{
    /** The address chosen and the provider found for it, until the mailbox is connected (this session only). */
    private const DRAFT = 'settings.email.draft';

    /** A sign-in with Google or Microsoft under way: which, its state and PKCE verifier, for the answer to match. */
    private const SIGNING_IN = 'settings.email.signing_in';

    public function __construct(private MailboxProviders $providers, private MailboxTransports $transports) {}

    public function show(Request $request): Response
    {
        $account = OrganizationEmailAccount::with('baaConfirmedBy:id,name')->first();
        $draft = $request->session()->get(self::DRAFT);
        $step = match (true) {
            $request->query('change') === 'address' || ($account === null && $draft === null) => 'address',
            $draft !== null => 'connect',
            $account->status === ConnectionStatus::Off => 'turn_on',
            default => 'on',
        };
        $address = $draft['address'] ?? $account?->address;

        return Inertia::render('settings/Email', [
            'step' => $step,
            'draft' => [
                'address' => $address ?? '',
                'sender_name' => $draft['sender_name'] ?? $account?->sender_name ?? OrganizationSettings::current()->messageName(),
            ],
            'provider' => ($provider = match (true) {
                $draft !== null => $draft['provider'],
                $account !== null => $this->providers->byKey($account->provider, $account->address),
                default => null,
            }) ? [
                ...$provider,
                'sign_in_name' => $provider['sign_in'] ? OAuthMailbox::for(MailboxSignIn::from($provider['sign_in']))->name() : null,
                'sign_in_ready' => $provider['sign_in'] !== null && OAuthMailbox::for(MailboxSignIn::from($provider['sign_in']))->isReady(),
            ] : null,
            'account' => $account ? [
                'address' => $account->address,
                'from' => $account->from(),
                'server' => $account->sign_in === MailboxSignIn::Password ? "{$account->smtp_host}:{$account->smtp_port} · {$account->smtp_security->label()}" : null,
                'smtp' => $account->sign_in === MailboxSignIn::Password ? ['host' => $account->smtp_host, 'port' => $account->smtp_port, 'security' => $account->smtp_security->value, 'username' => $account->username] : null,
                'signed_in_with' => $account->sign_in === MailboxSignIn::Password ? null : ucfirst($account->sign_in->value),
                'status' => badge($account->status),
                'paused_reason' => $account->paused_reason,
                'checked' => $account->checked_at?->diffForHumans(),
                'baa' => $account->baa_confirmed_at ? collect([$account->baaConfirmedBy?->name, $account->baa_confirmed_at->setTimezone(Organization::current()->timezone)->format('M j, Y')])->filter()->join(', ') : null,
            ] : null,
            'securities' => SmtpSecurity::options(),
            'month' => $account === null || $account->status === ConnectionStatus::Off ? null : $this->thisMonth(),
            'testSentTo' => TestCode::pendingFor($request, 'email'),
            'adminConsentUrl' => $request->session()->get('email.admin_consent'),
        ]);
    }

    /** The address and name: the provider is found from the domain, so the next step asks only for what it needs. */
    public function address(ChooseMailboxAddressRequest $request): RedirectResponse
    {
        $request->session()->put(self::DRAFT, [
            ...$request->only('address', 'sender_name'),
            'provider' => $this->providers->forAddress($request->input('address')),
        ]);

        return to_route('settings.email');
    }

    /**
     * Signs in to the mail server before anything is kept: on a server out of reach, the other usual
     * port and encryption are tried too. A new address starts over (a test and the BAA again); a new
     * password for the same one keeps it as it was, and a paused one comes back on.
     */
    public function connect(ConnectMailboxRequest $request, CheckEmail $check): RedirectResponse
    {
        $account = OrganizationEmailAccount::first();
        $draft = $request->session()->get(self::DRAFT) ?? ($account ? ['address' => $account->address, 'sender_name' => $account->sender_name, 'provider' => $this->providers->byKey($account->provider, $account->address)] : null);
        abort_if($draft === null, 409, 'Choose the address first.');

        $server = $this->signInToServer($request->input('smtp_host'), (int) $request->input('smtp_port'), SmtpSecurity::from($request->input('smtp_security')), $request->input('username'), $request->input('password'));

        $account ??= new OrganizationEmailAccount;
        if ($account->exists && $account->address !== $draft['address']) {
            $account->fill(['status' => ConnectionStatus::Off, 'paused_reason' => null, 'baa_confirmed_at' => null, 'baa_confirmed_by_user_id' => null]);
        }
        $account->fill([
            'sign_in' => MailboxSignIn::Password,
            'provider' => $draft['provider']['key'],
            'address' => $draft['address'],
            'sender_name' => $draft['sender_name'],
            'smtp_host' => $request->input('smtp_host'),
            ...$server,
            'username' => $request->input('username'),
            'secret' => $request->input('password'),
            'checked_at' => now(),
        ])->save();
        $request->session()->forget(self::DRAFT);
        if ($account->status === ConnectionStatus::Paused) {
            $check->handle($account);
        }

        return to_route('settings.email')->with('success', "Connected to {$account->address}.");
    }

    /** Off to Google or Microsoft to sign in (the address filled in), asking only to send email: back at finishSignIn. */
    public function startSignIn(Request $request, string $provider): HttpResponse
    {
        $api = OAuthMailbox::for(MailboxSignIn::from($provider));
        abort_unless($api->isReady(), 404);
        $address = $request->session()->get(self::DRAFT)['address'] ?? OrganizationEmailAccount::value('address');
        abort_if($address === null, 409, 'Choose the address first.');

        $state = Str::random(40);
        $verifier = Str::random(64);
        $request->session()->put(self::SIGNING_IN, ['provider' => $provider, 'state' => $state, 'verifier' => $verifier]);

        return Inertia::location($api->authorizeUrl($state, $verifier, $address));
    }

    /**
     * The provider's answer: the mailbox it signed in to is connected (a new address starts over, the
     * same one keeps its test and BAA, and a paused one comes back on). One that isn't the address typed
     * is the one emails go from, and the clinic is told so. An organization that keeps app approval to
     * its admins gets the link its admin approves Vistora at.
     */
    public function finishSignIn(Request $request, CheckEmail $check, string $provider): RedirectResponse
    {
        $api = OAuthMailbox::for(MailboxSignIn::from($provider));
        if ($request->query('admin_consent') !== null) {   // an admin approved Vistora for their organization
            return to_route('settings.email')->with('success', "Vistora is approved for your organization. Now sign in with {$api->name()}.");
        }
        $pending = $request->session()->pull(self::SIGNING_IN);
        if ($pending === null || $pending['provider'] !== $provider || ! hash_equals($pending['state'], (string) $request->query('state'))) {
            return to_route('settings.email')->with('warning', "That sign-in didn’t start here. Sign in with {$api->name()} again.");
        }
        if ($request->query('error') !== null || $request->query('code') === null) {
            return $api instanceof MicrosoftMailApi && $this->needsAdmin((string) $request->query('error'), (string) $request->query('error_description'))
                ? to_route('settings.email')->with('email.admin_consent', $api->adminConsentUrl())   // the page says it, with the link
                : to_route('settings.email')->with('warning', "{$api->name()} didn’t connect the mailbox. Sign in with {$api->name()} again when you’re ready.");
        }

        try {
            $signedIn = $api->exchange((string) $request->query('code'), $pending['verifier']);
        } catch (MailboxApiException $error) {
            return to_route('settings.email')->with('warning', $error->getMessage());
        }

        $account = OrganizationEmailAccount::first();
        $draft = $request->session()->pull(self::DRAFT) ?? ['address' => $account?->address, 'sender_name' => $account?->sender_name ?? OrganizationSettings::current()->messageName()];
        $account ??= new OrganizationEmailAccount;
        if ($account->exists && $account->address !== $signedIn['address']) {
            $account->fill(['status' => ConnectionStatus::Off, 'paused_reason' => null, 'baa_confirmed_at' => null, 'baa_confirmed_by_user_id' => null]);
        }
        $account->fill([
            'sign_in' => $api->signIn(),
            'provider' => $provider,
            'address' => $signedIn['address'],
            'sender_name' => $draft['sender_name'],
            'smtp_host' => null, 'smtp_port' => null, 'smtp_security' => null, 'username' => null,
            'secret' => $signedIn['refresh_token'],
            'access_token' => $signedIn['access_token'],
            'access_token_expires_at' => $signedIn['expires_at'],
            'checked_at' => now(),
        ])->save();
        if ($account->status === ConnectionStatus::Paused) {
            $check->handle($account);
        }

        return $signedIn['address'] === $draft['address']
            ? to_route('settings.email')->with('success', "Connected to {$signedIn['address']} with {$api->name()}.")
            : to_route('settings.email')->with('warning', "You signed in to {$api->name()} as {$signedIn['address']}, so emails go from that address. To use {$draft['address']}, choose Change and sign in to it.");
    }

    /** A code by email, from the mailbox itself: email goes on only once it arrived. */
    public function test(SendEmailTestRequest $request, ClinicMailbox $mailbox): RedirectResponse
    {
        $account = OrganizationEmailAccount::firstOrFail();
        $code = TestCode::issue($request, 'email', $request->input('to'), 'to');
        try {
            $mailbox->mailerFor($account)->to($request->input('to'))->send((new MailboxTest(Organization::current()->name, $code))->from($account->address, $account->sender_name));
        } catch (TransportExceptionInterface $failure) {
            throw ValidationException::withMessages(['to' => 'The test didn’t go: '.MailboxError::from($failure)->getMessage()]);
        }

        return back()->with('success', "Test email sent to {$request->input('to')}. Type the code it shows (look in spam too).");
    }

    public function turnOn(TurnOnEmailRequest $request): RedirectResponse
    {
        if (! TestCode::proves($request, 'email', $request->input('code'))) {
            throw ValidationException::withMessages(['code' => "That isn't the code from the test email (or it's over 10 minutes old)."]);
        }
        $account = OrganizationEmailAccount::firstOrFail();
        $isFree = $this->providers->byKey($account->provider, $account->address)['free'];
        if (! $isFree && ! $request->boolean('has_baa')) {
            throw ValidationException::withMessages(['has_baa' => "Emails carry clients' appointments: confirm your BAA with your email provider first."]);
        }

        $account->update(['status' => ConnectionStatus::On, 'paused_reason' => null, 'baa_confirmed_at' => $isFree ? null : now(), 'baa_confirmed_by_user_id' => $isFree ? null : $request->user()->id]);
        TestCode::forget($request, 'email');

        return to_route('settings.email')->with('success', "Email is on: clients’ emails go from {$account->address} from now on.");
    }

    /** Signs in again now: on again once it can. */
    public function check(CheckEmail $check): RedirectResponse
    {
        $why = $check->handle(OrganizationEmailAccount::firstOrFail());

        return back()->with($why ? 'warning' : 'success', $why ?? 'Your mailbox signs in: all good.');
    }

    /** Forgets the mailbox and its password or sign-in (taking a Google one back there too): emails go from Vistora again. Nothing changes in the mailbox. */
    public function destroy(Request $request): RedirectResponse
    {
        $account = OrganizationEmailAccount::first();
        if ($account !== null && $account->sign_in !== MailboxSignIn::Password) {
            OAuthMailbox::for($account->sign_in)->revoke($account->secret);   // Vistora's access ends there too, where the provider allows it
        }
        $account?->delete();
        $request->session()->forget(self::DRAFT);

        return to_route('settings.email')->with('success', 'Your mailbox is disconnected: emails go from Vistora until one is on again.');
    }

    /** Microsoft's word that only the organization's admin may approve Vistora (AADSTS65001, AADSTS90094). */
    private function needsAdmin(string $error, string $description): bool
    {
        return $error === 'consent_required' || str_contains($description, 'AADSTS65001') || str_contains($description, 'AADSTS90094') || str_contains(mb_strtolower($description), 'admin');
    }

    /**
     * The server takes this sign-in, as given or on the other usual port and encryption when it can't
     * be reached as given.
     *
     * @return array{smtp_port: int, smtp_security: SmtpSecurity} where it signed in
     *
     * @throws ValidationException why it didn't, on the field to change
     */
    private function signInToServer(string $host, int $port, SmtpSecurity $security, string $username, string $password): array
    {
        $other = $security === SmtpSecurity::Ssl ? SmtpSecurity::Tls : SmtpSecurity::Ssl;
        $tries = [[$port, $security], ...($port === $security->port() ? [[$other->port(), $other]] : [])];

        foreach ($tries as $i => [$tryPort, $trySecurity]) {
            try {
                $this->transports->check($this->transports->smtp($host, $tryPort, $trySecurity, $username, $password));

                return ['smtp_port' => $tryPort, 'smtp_security' => $trySecurity];
            } catch (MailboxError $error) {
                if ($error->isSignInRefused()) {
                    throw ValidationException::withMessages(['password' => $error->getMessage()]);
                }
                if (! $error->isForLater()) {
                    throw ValidationException::withMessages(['smtp_host' => $error->getMessage()]);
                }
                if ($i === count($tries) - 1) {
                    throw ValidationException::withMessages(['smtp_host' => count($tries) > 1
                        ? "Couldn’t reach {$host} on port {$port} or {$tryPort}: check the server name with your email provider, or try again in a few minutes."
                        : $error->getMessage()]);
                }
            }
        }

        throw ValidationException::withMessages(['smtp_host' => 'The mail server didn’t answer.']);   // never reached: the last try throws
    }

    /** @return array{sent: int, failed: int} this month's emails to clients */
    private function thisMonth(): array
    {
        $counts = PatientMessage::query()->where('channel', Channel::Email)->where('direction', Direction::Outbound)->where('created_at', '>=', now()->startOfMonth())
            ->toBase()->selectRaw('status, count(*) AS n')->groupBy('status')->pluck('n', 'status');

        return ['sent' => (int) $counts->sum(), 'failed' => (int) ($counts[MessageStatus::Failed->value] ?? 0)];
    }
}
