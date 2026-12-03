<?php

namespace App\Services\Sms;

use App\Enums\NumberRegistration;
use App\Models\OrganizationMessagingAccount;
use App\Support\UsPhone;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * A clinic's Twilio account, through Twilio's REST API (no SDK): what it is, its numbers, sending a
 * text, and pointing a number's incoming texts at us. Every failure is a TwilioError.
 */
final class TwilioClient
{
    private const API = 'https://api.twilio.com/2010-04-01';

    private const MESSAGING = 'https://messaging.twilio.com/v1';

    public function __construct(private string $accountSid, #[\SensitiveParameter] private string $authToken) {}

    public static function for(OrganizationMessagingAccount $account): self
    {
        return new self($account->account_sid, $account->auth_token);
    }

    /**
     * The account's name, whether Twilio lets it send, and its balance (null where Twilio won't say,
     * e.g. a subaccount).
     *
     * @return array{name: string, status: string, balance_cents: ?int, currency: ?string}
     */
    public function account(): array
    {
        $account = $this->get('.json');
        $balance = rescue(fn () => $this->get('/Balance.json'), null, report: false);

        return [
            'name' => (string) $account['friendly_name'],
            'status' => (string) $account['status'],
            'balance_cents' => $balance ? to_cents($balance['balance']) : null,
            'currency' => $balance['currency'] ?? null,
        ];
    }

    /** @return list<array{sid: string, number: string, sms: bool}> the account's numbers (the first hundred) */
    public function numbers(): array
    {
        return collect($this->get('/IncomingPhoneNumbers.json', ['PageSize' => 100])['incoming_phone_numbers'] ?? [])
            ->map(fn (array $number) => ['sid' => $number['sid'], 'number' => $number['phone_number'], 'sms' => (bool) ($number['capabilities']['sms'] ?? false)])
            ->values()->all();
    }

    /**
     * Whether the number may text as a business (A2P 10DLC): registration lives on a Messaging Service
     * that holds the number, and its campaign's status.
     */
    public function registrationOf(string $numberSid, string $number): NumberRegistration
    {
        if (UsPhone::isTollFree($number)) {
            return NumberRegistration::TollFree;
        }

        $service = $this->serviceHolding($numberSid);
        if ($service === null) {
            return NumberRegistration::NotRegistered;   // in no Messaging Service: nothing registers it
        }
        $campaign = $this->call(fn () => $this->http()->get(self::MESSAGING."/Services/{$service['sid']}/Compliance/Usa2p"))['compliance'][0] ?? null;

        return match ($campaign['campaign_status'] ?? null) {
            null => NumberRegistration::NotRegistered,
            'VERIFIED' => NumberRegistration::Registered,
            'FAILED', 'SUSPENDED' => NumberRegistration::Failed,
            default => NumberRegistration::Pending,
        };
    }

    /** @return ?array<string, mixed> the Messaging Service the number is in, as Twilio lists it; null: none */
    private function serviceHolding(string $numberSid): ?array
    {
        foreach ($this->call(fn () => $this->http()->get(self::MESSAGING.'/Services', ['PageSize' => 50]))['services'] ?? [] as $service) {
            $numbers = $this->call(fn () => $this->http()->get(self::MESSAGING."/Services/{$service['sid']}/PhoneNumbers", ['PageSize' => 1000]))['phone_numbers'] ?? [];
            if (collect($numbers)->contains('sid', $numberSid)) {
                return $service;
            }
        }

        return null;
    }

    /**
     * Texts to this number come to us (TwilioWebhooks). A number in a Messaging Service (as A2P 10DLC
     * registration needs) gets its texts there unless the service defers to the number's own webhook:
     * then they'd never reach us, so the number is refused with the one setting to change.
     */
    public function pointTextsHere(string $numberSid): void
    {
        $this->call(fn () => $this->http()->asForm()->post($this->url("/IncomingPhoneNumbers/{$numberSid}.json"), [
            'SmsUrl' => TwilioWebhooks::url('inbound'),
            'SmsMethod' => 'POST',
        ]));

        $service = $this->serviceHolding($numberSid);
        if ($service !== null && ($service['use_inbound_webhook_on_number'] ?? false) !== true) {
            throw new TwilioError(409, null, "This number is in the Messaging Service \"{$service['friendly_name']}\", which keeps incoming texts to itself. In Twilio → Messaging → Services → {$service['friendly_name']} → Integration, choose \"Defer to sender's webhook\", then choose the number here again.");
        }
    }

    /** @return string Twilio's id for the text (SM…) */
    public function send(string $from, string $to, string $body): string
    {
        return $this->call(fn () => $this->http()->asForm()->post($this->url('/Messages.json'), [
            'From' => $from,
            'To' => $to,
            'Body' => $body,
            'StatusCallback' => TwilioWebhooks::url('status'),
        ]))['sid'];
    }

    private function get(string $path, array $query = []): array
    {
        return $this->call(fn () => $this->http()->get($this->url($path), $query));
    }

    private function http(): PendingRequest
    {
        return Http::withBasicAuth($this->accountSid, $this->authToken)->acceptJson()->timeout(15)->connectTimeout(5);
    }

    private function url(string $path): string
    {
        return self::API."/Accounts/{$this->accountSid}{$path}";
    }

    /**
     * @param  \Closure(): Response  $request
     * @return array<string, mixed>
     */
    private function call(\Closure $request): array
    {
        try {
            $response = $request();
        } catch (ConnectionException) {
            throw new TwilioError(0, null, "Couldn't reach Twilio. Try again in a minute.");
        }

        if ($response->failed()) {
            $code = is_numeric($response->json('code')) ? (int) $response->json('code') : null;
            throw new TwilioError($response->status(), $code, TwilioError::reason($code) ?? "Twilio answered {$response->status()}.");
        }

        return $response->json() ?? [];
    }
}
