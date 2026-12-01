<?php

namespace App\Actions\Agent;

use App\Models\AgentEscalationRule;
use App\Models\ClinicSettings;
use App\Models\Organization;
use App\Services\SmsService;
use Throwable;

/**
 * Texts the clinic's urgent-alert number (Settings → Clinic) the moment Pulse hands over a crisis:
 * the kind of crisis, the time and the number to call back. No name and nothing the caller said.
 * In a small practice the clinician is often in session; this is how they know to call back first.
 */
class AlertClinician
{
    public function __construct(private SmsService $sms) {}

    /** @return bool whether a text went out (no number set, or the send failed: false) */
    public function handle(Organization $clinic, ?AgentEscalationRule $rule, ?string $callbackPhone, string $timezone): bool
    {
        $to = ClinicSettings::for($clinic->id)->urgent_alert_phone;
        if (! $to) {
            return false;
        }

        $what = $rule?->name ?? 'a crisis';
        $callBack = $callbackPhone ? ' Call back: '.phone_format($callbackPhone).'.' : '';
        $at = now($timezone)->format('g:i A');

        try {
            $this->sms->send($to, "URGENT · {$clinic->name}: Pulse took a call about {$what} at {$at}. It read the 988/911 script.{$callBack} Details in your Vistora inbox.");

            return true;
        } catch (Throwable $failure) {
            report($failure);

            return false;
        }
    }
}
