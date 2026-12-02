<?php

namespace App\Support\Settings;

use App\Models\AgentEscalationRule;
use App\Models\ApiClient;
use App\Models\AppointmentType;
use App\Models\ClinicSettings;
use App\Models\Constant;
use App\Models\FormTemplate;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Provider;
use App\Models\ScheduleTemplate;

/**
 * The Settings home: a line on how each page is set today ("Reminder 24 hours before"), whether it
 * needs attention, and the steps a new clinic still has to take before it can see patients and let
 * Pulse answer. A few counts per clinic: cheap enough to work out on every visit.
 */
final class SettingsOverview
{
    /** @return array<string, array{text: string, attention: bool}> page key => summary */
    public static function summaries(): array
    {
        $clinic = Organization::current();
        $settings = ClinicSettings::current();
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
            'forms' => ['text' => self::count(FormTemplate::offered()->count(), 'form').' in use · '.FormTemplate::offered()->where('is_for_new_clients', true)->count().clinic_words(' sent to new :people'), 'attention' => false],
            'pulse' => ['text' => $ready['ready'] ? 'Ready to take calls' : 'Not ready: '.count($ready['missing']).' to do', 'attention' => ! $ready['ready']],
            'pulse-safety' => ['text' => "{$approved} of {$total} rules approved", 'attention' => ! AgentEscalationRule::crisisRulesApproved()],
            'caller-identity' => ['text' => $settings->identity_check->label(), 'attention' => false],
            'crisis-alerts' => ['text' => $settings->urgent_alert_phone ? 'Texts '.phone_format($settings->urgent_alert_phone) : 'No one is alerted', 'attention' => $settings->urgent_alert_phone === null],
            'lookup-lists' => ['text' => self::count(Constant::count(), 'list'), 'attention' => false],
        ];
    }

    /**
     * What a clinic does before it sees patients, in order, each with where to do it.
     *
     * @return list<array{label: string, done: bool, route: string}>
     */
    public static function checklist(): array
    {
        $clinic = Organization::current();

        return [
            ['label' => 'Add the legal name and NPI', 'done' => filled($clinic->legal_name) && filled($clinic->npi), 'route' => route('settings.profile')],
            ['label' => 'Add a location with its address and phone', 'done' => Location::where('is_active', true)->whereNotNull('address_line1')->whereNotNull('phone')->exists(), 'route' => route('settings.locations.index')],
            ['label' => 'Add your providers', 'done' => Provider::where('is_active', true)->exists(), 'route' => route('providers.index')],
            ['label' => 'Set their working hours', 'done' => ScheduleTemplate::exists(), 'route' => route('schedules.index')],
            ['label' => clinic_words('Choose the :visits you offer'), 'done' => AppointmentType::where('is_active', true)->exists(), 'route' => route('settings.visit-types.index')],
            ['label' => clinic_words('Put your own words in the intake forms :people sign'), 'done' => FormTemplate::offered()->exists(), 'route' => route('settings.forms.index')],
            ['label' => 'Have a clinician approve the crisis rules', 'done' => AgentEscalationRule::crisisRulesApproved(), 'route' => route('settings.pulse-safety.index')],
            ['label' => 'Choose who is texted in a crisis', 'done' => ClinicSettings::current()->urgent_alert_phone !== null, 'route' => route('settings.crisis-alerts')],
            ['label' => 'Connect Pulse to your phone line', 'done' => ApiClient::where('is_active', true)->whereNotNull('last_used_at')->exists(), 'route' => route('settings.pulse')],
        ];
    }

    private static function count(int $count, string $noun): string
    {
        return $count.' '.$noun.($count === 1 ? '' : 's');
    }
}
