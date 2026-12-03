<?php

namespace App\Support\Settings;

use App\Models\AgentEscalationRule;
use App\Models\AppointmentType;
use App\Models\Constant;
use App\Models\FormTemplate;
use App\Models\Location;
use App\Models\Organization;
use App\Models\OrganizationSettings;

/**
 * The Settings home: a line on how each page is set today ("Reminder 24 hours before"), whether it
 * needs attention (the steps a new clinic still has to take are SetupChecklist's). A few counts per
 * clinic: cheap enough to work out on every visit.
 */
final class SettingsOverview
{
    /** @return array<string, array{text: string, attention: bool}> page key => summary */
    public static function summaries(): array
    {
        $clinic = Organization::current();
        $settings = OrganizationSettings::current();
        $rules = AgentEscalationRule::where('is_active', true);
        $approved = (clone $rules)->whereNotNull('approved_at')->count();
        $total = (clone $rules)->count();
        $ready = PulseReadiness::check();

        return [
            'profile' => ['text' => $clinic->name.' · '.(config('ui.timezones')[$clinic->timezone] ?? $clinic->timezone).' time', 'attention' => false],
            'locations' => ['text' => self::count(Location::where('is_active', true)->count(), 'location').' open', 'attention' => ! Location::where('is_active', true)->exists()],
            'booking' => ['text' => "Times every {$settings->slot_step_minutes} min · ".($settings->late_cancel_hours > 0 ? "late within {$settings->late_cancel_hours} h" : 'no late-cancellation policy'), 'attention' => false],
            'texts' => ['text' => $settings->reminder_hours > 0 ? clinic_words("Reminder {$settings->reminder_hours} hours before each :visit") : 'No reminders', 'attention' => false],
            'visit-types' => ['text' => self::count(AppointmentType::where('is_active', true)->count(), clinic_words(':visit type')).' · '.AppointmentType::where('is_active', true)->where('can_patient_book', true)->count().' online', 'attention' => ! AppointmentType::where('is_active', true)->exists()],
            'forms' => ['text' => self::count(FormTemplate::offered()->count(), 'form').' in use · '.FormTemplate::offered()->where('is_for_new_patients', true)->count().clinic_words(' sent to new :people'), 'attention' => false],
            'pulse' => ['text' => $ready['ready'] ? 'Ready to take calls' : 'Not ready: '.count($ready['missing']).' to do', 'attention' => ! $ready['ready']],
            'pulse-safety' => ['text' => "{$approved} of {$total} rules approved", 'attention' => ! AgentEscalationRule::crisisRulesApproved()],
            'caller-identity' => ['text' => $settings->identity_check->label(), 'attention' => false],
            'crisis-alerts' => ['text' => $settings->urgent_alert_phone ? 'Texts '.phone_format($settings->urgent_alert_phone) : 'No one is alerted', 'attention' => $settings->urgent_alert_phone === null],
            'lookup-lists' => ['text' => self::count(Constant::count(), 'list'), 'attention' => false],
        ];
    }

    private static function count(int $count, string $noun): string
    {
        return $count.' '.$noun.($count === 1 ? '' : 's');
    }
}
