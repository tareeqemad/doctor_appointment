<?php

namespace App\Actions\Texting;

use App\Enums\ConnectionStatus;
use App\Enums\NumberRegistration;
use App\Enums\Permission;
use App\Models\Organization;
use App\Models\OrganizationMessagingAccount;
use App\Models\User;
use App\Notifications\ConnectionNeedsAttention;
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
    public function handle(OrganizationMessagingAccount $account): ?string
    {
        $account->loadMissing('phoneNumber');
        $wasOn = $account->status === ConnectionStatus::On;
        $balanceBefore = $account->balance_cents;

        try {
            $twilio = TwilioClient::for($account)->account();
        } catch (TwilioError $error) {
            // a refused account decides on or paused; Twilio out of reach decides nothing
            $error->isAboutTheAccount() ? $this->settle($account, $error->getMessage()) : $account->update(['checked_at' => now()]);
            $this->tellAdmins($account, $wasOn, $balanceBefore, $error->getMessage());

            return $error->getMessage();
        }

        $account->fill(['account_name' => $twilio['name'], 'balance_cents' => $twilio['balance_cents'], 'balance_currency' => $twilio['currency']]);
        $why = match (true) {
            $twilio['status'] !== 'active' => "Twilio {$twilio['status']} the account. This is often a balance that ran out: add funds in Twilio.",
            $twilio['balance_cents'] !== null && $twilio['balance_cents'] <= 0 => 'The Twilio balance ran out: add funds in Twilio.',
            default => null,
        };
        $this->settle($account, $why);
        $this->checkRegistration($account);
        $this->tellAdmins($account, $wasOn, $balanceBefore, $why);

        return $why;
    }

    /** On or paused, as Twilio answered: on pauses with why, paused comes back on. */
    private function settle(OrganizationMessagingAccount $account, ?string $why): void
    {
        $account->checked_at = now();
        if ($why !== null && $account->status === ConnectionStatus::On) {
            $account->fill(['status' => ConnectionStatus::Paused, 'paused_reason' => mb_substr($why, 0, 200)]);
        } elseif ($why === null && $account->status === ConnectionStatus::Paused) {
            $account->fill(['status' => ConnectionStatus::On, 'paused_reason' => null]);
        }
        $account->save();
    }

    /**
     * The number's A2P 10DLC registration, as Twilio says now, until it is registered (then it stays so:
     * no calls every hour for an answer that doesn't change); kept as it was when Twilio can't say.
     */
    private function checkRegistration(OrganizationMessagingAccount $account): void
    {
        $number = $account->phoneNumber;
        if ($number?->provider_sid === null || $number->registration === NumberRegistration::Registered) {
            return;
        }

        try {
            $number->update(['registration' => TwilioClient::for($account)->registrationOf($number->provider_sid, $number->number)]);
        } catch (TwilioError $error) {
            report($error);
        }
    }

    /** Tells the clinic's admins what changed: texting paused just now, or the balance just went low. */
    private function tellAdmins(OrganizationMessagingAccount $account, bool $wasOn, ?int $balanceBefore, ?string $why): void
    {
        $low = (int) config('services.sms.low_balance_cents');
        $justPaused = $wasOn && $account->status === ConnectionStatus::Paused;
        $justLow = $account->status === ConnectionStatus::On && $account->balance_cents !== null && $account->balance_cents > 0 && $account->balance_cents < $low && ($balanceBefore === null || $balanceBefore >= $low);
        if (! $justPaused && ! $justLow) {
            return;
        }

        $clinic = Organization::find($account->organization_id)->name;
        Notification::send(User::withPermissionIn(Permission::SettingsManage, $account->organization_id)->get(), $justPaused
            ? new ConnectionNeedsAttention($clinic, 'texting is paused', $why ?? '', 'Meanwhile clients get their messages by email where they agreed to it, and the ones that must reach them become calls in your inbox. Texting comes back on by itself once Twilio sends again.')
            : new ConnectionNeedsAttention($clinic, 'your Twilio balance is low', 'Your Twilio balance is '.money($account->balance_cents).'.', 'Texts stop when it runs out. Add funds in Twilio, or turn on auto-recharge there.'));
    }
}
