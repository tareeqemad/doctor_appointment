<?php

namespace App\Actions\Agent;

use App\Enums\Permission;
use App\Models\AgentEscalationRule;
use App\Models\Organization;
use App\Models\OrganizationSettings;
use App\Models\User;
use App\Notifications\CrisisAlert;
use App\Services\Sms\TextingUnavailable;
use App\Services\SmsService;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Tells the clinic at once that something needs a clinician now: Pulse handed over a crisis (handle), or
 * a client answered a safety question on a questionnaire (aboutAnswer). A text to its urgent-alert number
 * (Settings → Crisis alerts) says what, when, and the number to call back. No name, nothing the client
 * said or answered. In a small practice the clinician is often in session; this is how they know first.
 *
 * It never waits on texting: with no number set, texting off or paused, or a text that failed, the
 * clinic's admins are emailed the same words instead (CrisisAlert).
 */
class AlertClinician
{
    public function __construct(private SmsService $sms) {}

    /** @return bool whether someone was told (texted, or else emailed) */
    public function handle(Organization $clinic, ?AgentEscalationRule $rule, ?string $callbackPhone, string $timezone): bool
    {
        $what = $rule?->name ?? 'a crisis';
        $callBack = $callbackPhone ? phone_format($callbackPhone) : null;
        $at = now($timezone)->format('g:i A');

        return $this->alert(
            $clinic,
            "URGENT · {$clinic->name}: Pulse took a call about {$what} at {$at}. It read the 988/911 script.".($callBack ? " Call back: {$callBack}." : '').' Details in your Vistora inbox.',
            "Pulse took a call about {$what}",
            ["Pulse took a call about {$what} at {$at} and read the 988/911 script.", $callBack ? "Call back: {$callBack}." : 'The caller left no number.'],
        );
    }

    /** A client answered a safety question on a questionnaire (PHQ-9's 9th, above 0): their provider has an urgent task. */
    public function aboutAnswer(Organization $clinic, string $questionnaire, string $timezone): bool
    {
        $at = now($timezone)->format('g:i A');

        return $this->alert(
            $clinic,
            "URGENT · {$clinic->name}: a client answered a safety question on a {$questionnaire} at {$at}. Details in your Vistora inbox.",
            "a safety answer on a {$questionnaire}",
            ["A client answered a safety question on a {$questionnaire} at {$at}.", 'Their provider has an urgent task in the inbox.'],
        );
    }

    /** @param  list<string>  $emailLines */
    private function alert(Organization $clinic, string $text, string $emailSubject, array $emailLines): bool
    {
        $to = OrganizationSettings::for($clinic->id)->urgent_alert_phone;
        $whyNotTexted = $to ? $this->text($clinic->id, $to, $text) : 'no on-call mobile is set (Settings → Crisis alerts).';

        return $whyNotTexted === null || $this->email($clinic, new CrisisAlert($clinic->name, $emailSubject, $emailLines, $whyNotTexted));
    }

    /** @return ?string why the text didn't go, or null */
    private function text(int $organizationId, string $to, string $body): ?string
    {
        try {
            $this->sms->send($organizationId, $to, $body);

            return null;
        } catch (TextingUnavailable) {
            return "the clinic's texting isn't on (Settings → Texting).";
        } catch (Throwable $failure) {
            report($failure);

            return 'the text failed to send.';
        }
    }

    /** To the clinic's admins, now, not queued (it can't wait behind other work); a mail server down never stops the handover itself. */
    private function email(Organization $clinic, CrisisAlert $alert): bool
    {
        $admins = User::withPermissionIn(Permission::SettingsManage, $clinic->id)->get();
        if ($admins->isEmpty()) {
            return false;
        }

        try {
            Notification::sendNow($admins, $alert);

            return true;
        } catch (Throwable $failure) {
            report($failure);

            return false;
        }
    }
}
