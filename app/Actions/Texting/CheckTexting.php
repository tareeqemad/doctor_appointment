<?php

namespace App\Actions\Texting;

use App\Enums\TextingStatus;
use App\Models\ClinicMessagingAccount;
use App\Services\Sms\TwilioClient;
use App\Services\Sms\TwilioError;

/**
 * Reads the clinic's Twilio account as it is now: its name and balance, and whether Twilio lets it
 * send. Texting that was on pauses when it can't (and says why); texting that paused comes back on
 * once it can.
 */
class CheckTexting
{
    /** @return ?string why it can't send, or null */
    public function handle(ClinicMessagingAccount $account): ?string
    {
        try {
            $twilio = TwilioClient::for($account)->account();
        } catch (TwilioError $error) {
            $this->record($account, $error->getMessage(), $error->isAboutTheAccount());

            return $error->getMessage();
        }

        $account->fill(['account_name' => $twilio['name'], 'balance_cents' => $twilio['balance_cents'], 'balance_currency' => $twilio['currency']]);
        $why = match (true) {
            ! $twilio['is_active'] => "Twilio {$twilio['status']} the account. This is often a balance that ran out: add funds in Twilio.",
            $twilio['balance_cents'] !== null && $twilio['balance_cents'] <= 0 => 'The Twilio balance ran out: add funds in Twilio.',
            default => null,
        };
        $this->record($account, $why, true);

        return $why;
    }

    /** `$settles`: the answer is about the account (not "Twilio couldn't be reached"), so it decides on or paused. */
    private function record(ClinicMessagingAccount $account, ?string $why, bool $settles): void
    {
        $account->checked_at = now();
        if ($settles && $why !== null && $account->status === TextingStatus::On) {
            $account->fill(['status' => TextingStatus::Paused, 'paused_reason' => mb_substr($why, 0, 200)]);
        } elseif ($settles && $why === null && $account->status === TextingStatus::Paused) {
            $account->fill(['status' => TextingStatus::On, 'paused_reason' => null]);
        }
        $account->save();
    }
}
