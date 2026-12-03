<?php

namespace App\Services;

use App\Actions\Texting\CheckTexting;
use App\Enums\ConnectionStatus;
use App\Models\OrganizationMessagingAccount;
use App\Services\Sms\TextingUnavailable;
use App\Services\Sms\TwilioClient;
use App\Services\Sms\TwilioError;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Sends one text for a clinic (services.sms.driver):
 *
 *  - 'log' (development, tests): records that a text went to a number ending in 1234, never the words or the number.
 *  - 'clinic': from the clinic's own Twilio account and number (Settings → Texting), billed to it. When
 *    Twilio refuses the account itself (a changed token, a suspended account), the account is checked
 *    (CheckTexting): texting pauses and the clinic's admins are told why; one text Twilio won't take (a
 *    bad number) fails alone.
 */
class SmsService
{
    /** Whether a clinic's texts go out now: always into the log in development and tests; otherwise only from its own account, while it is on. */
    public static function canText(int $organizationId): bool
    {
        return config('services.sms.driver') === 'log'
            || OrganizationMessagingAccount::where('organization_id', $organizationId)->where('status', ConnectionStatus::On)->exists();
    }

    /**
     * @return string the provider's message id
     *
     * @throws TextingUnavailable the clinic's texting isn't on
     * @throws TwilioError Twilio didn't take this text
     */
    public function send(int $organizationId, string $toE164, string $body): string
    {
        if (config('services.sms.driver') === 'log') {
            return $this->log($toE164);
        }

        $account = OrganizationMessagingAccount::with('phoneNumber')->where('organization_id', $organizationId)->first();
        if ($account?->status !== ConnectionStatus::On) {
            throw new TextingUnavailable;
        }

        try {
            return TwilioClient::for($account)->send($account->phoneNumber->number, $toE164, $body);
        } catch (TwilioError $error) {
            if ($error->isAboutTheAccount()) {
                app(CheckTexting::class)->handle($account);   // Twilio says why; texting pauses and the admins are told
            }

            throw $error;
        }
    }

    /**
     * The provider sends the STOP / START / HELP replies itself, so the clinic sends none of its own:
     * Twilio does on every clinic's number (and lets nothing through to a number after STOP), a relay
     * when services.sms.provider_answers_keywords says so.
     */
    public static function providerAnswersKeywords(): bool
    {
        return config('services.sms.driver') === 'clinic' || config('services.sms.provider_answers_keywords');
    }

    private function log(string $toE164): string
    {
        $id = 'log-'.Str::lower(Str::ulid());
        Log::info('SMS not sent (log driver)', ['to' => '…'.substr($toE164, -4), 'id' => $id]);

        return $id;
    }
}
