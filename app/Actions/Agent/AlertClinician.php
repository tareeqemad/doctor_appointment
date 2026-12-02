<?php

namespace App\Actions\Agent;

use App\Enums\Permission;
use App\Models\AgentEscalationRule;
use App\Models\ClinicMessagingAccount;
use App\Models\ClinicSettings;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\CrisisAlert;
use App\Services\SmsService;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Tells the clinic at once that Pulse handed over a crisis: a text to its urgent-alert number (Settings
 * → Crisis alerts) with the kind of crisis, the time and the number to call back. No name and nothing
 * the caller said. In a small practice the clinician is often in session; this is how they know to
 * call back first.
 *
 * A crisis never waits on texting: with no number set, texting off or paused, or a text that failed,
 * the clinic's admins are emailed the same words instead (CrisisAlert).
 */
class AlertClinician
{
    public function __construct(private SmsService $sms) {}

    /** @return bool whether someone was told (texted, or else emailed) */
    public function handle(Organization $clinic, ?AgentEscalationRule $rule, ?string $callbackPhone, string $timezone): bool
    {
        $to = ClinicSettings::for($clinic->id)->urgent_alert_phone;
        $what = $rule?->name ?? 'a crisis';
        $callBack = $callbackPhone ? phone_format($callbackPhone) : null;
        $at = now($timezone)->format('g:i A');

        $whyNotTexted = match (true) {
            ! $to => 'no on-call mobile is set (Settings → Crisis alerts).',
            ! ClinicMessagingAccount::canText($clinic->id) => "the clinic's texting isn't on (Settings → Texting).",
            default => $this->text($to, "URGENT · {$clinic->name}: Pulse took a call about {$what} at {$at}. It read the 988/911 script.".($callBack ? " Call back: {$callBack}." : '').' Details in your Vistora inbox.'),
        };
        if ($whyNotTexted === null) {
            return true;
        }

        $admins = User::withPermissionIn(Permission::SettingsManage, $clinic->id)->get();

        // now, not queued: it can't wait behind other work; a mail server down never stops the handover itself
        return $admins->isNotEmpty() && rescue(fn () => Notification::sendNow($admins, new CrisisAlert($clinic->name, $what, $at, $callBack, $whyNotTexted)) ?? true, false);
    }

    /** @return ?string why the text didn't go, or null */
    private function text(string $to, string $body): ?string
    {
        try {
            $this->sms->send($to, $body);

            return null;
        } catch (Throwable $failure) {
            report($failure);

            return 'the text failed to send.';
        }
    }
}
