<?php

namespace App\Actions\Texting;

use App\Enums\Permission;
use App\Enums\TextingStatus;
use App\Models\ClinicMessagingAccount;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\TextingNeedsAttention;
use App\Services\Sms\TwilioClient;
use App\Services\Sms\TwilioError;
use Illuminate\Support\Facades\Notification;

/**
 * Reads the clinic's Twilio account as it is now: its name and balance, whether Twilio lets it send,
 * and whether its number is registered for business texting. Texting that was on pauses when Twilio
 * won't send (and the clinic's admins are emailed why); texting that paused comes back on once it
 * can. A balance that drops below services.sms.low_balance_cents is told to the admins once, as it
 * crosses. Run hourly (ClinicChore::CheckTexting), on "Check now", and when Twilio refuses a text.
 */
class CheckTexting
{
    /** @return ?string why it can't send, or null */
    public function handle(ClinicMessagingAccount $account): ?string
    {
        $account->loadMissing('phoneNumber');
        $wasOn = $account->status === TextingStatus::On;
        $balanceBefore = $account->balance_cents;

        try {
            $twilio = TwilioClient::for($account)->account();
        } catch (TwilioError $error) {
            $this->record($account, $error->getMessage(), settles: $error->isAboutTheAccount());

            return $this->told($account, $wasOn, $balanceBefore, $error->getMessage());
        }

        $account->fill(['account_name' => $twilio['name'], 'balance_cents' => $twilio['balance_cents'], 'balance_currency' => $twilio['currency']]);
        $why = match (true) {
            ! $twilio['is_active'] => "Twilio {$twilio['status']} the account. This is often a balance that ran out: add funds in Twilio.",
            $twilio['balance_cents'] !== null && $twilio['balance_cents'] <= 0 => 'The Twilio balance ran out: add funds in Twilio.',
            default => null,
        };
        $this->record($account, $why, settles: true);
        $this->checkRegistration($account);

        return $this->told($account, $wasOn, $balanceBefore, $why);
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

    /** The number's A2P 10DLC registration, as Twilio says now; kept as it was when Twilio can't say. */
    private function checkRegistration(ClinicMessagingAccount $account): void
    {
        $number = $account->phoneNumber;
        if ($number?->provider_sid === null) {
            return;
        }

        try {
            $number->update(['registration' => TwilioClient::for($account)->registrationOf($number->provider_sid, $number->number)]);
        } catch (TwilioError $error) {
            report($error);
        }
    }

    /** Tells the clinic's admins what changed: texting paused just now, or the balance just went low. */
    private function told(ClinicMessagingAccount $account, bool $wasOn, ?int $balanceBefore, ?string $why): ?string
    {
        $low = (int) config('services.sms.low_balance_cents');
        $clinic = Organization::find($account->organization_id)->name;
        $admins = fn () => User::withPermissionIn(Permission::SettingsManage, $account->organization_id)->get();

        if ($wasOn && $account->status === TextingStatus::Paused) {
            Notification::send($admins(), new TextingNeedsAttention($clinic, 'texting is paused', $why ?? '', 'Meanwhile clients get their messages by email where they agreed to it, and the ones that must reach them become calls in your inbox. Texting comes back on by itself once Twilio sends again.'));
        } elseif ($account->status === TextingStatus::On && $account->balance_cents !== null && $account->balance_cents > 0 && $account->balance_cents < $low && ($balanceBefore === null || $balanceBefore >= $low)) {
            Notification::send($admins(), new TextingNeedsAttention($clinic, 'your Twilio balance is low', 'Your Twilio balance is $'.number_format($account->balance_cents / 100, 2).'.', 'Texts stop when it runs out. Add funds in Twilio, or turn on auto-recharge there.'));
        }

        return $why;
    }
}
