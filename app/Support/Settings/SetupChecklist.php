<?php

namespace App\Support\Settings;

use App\Models\AgentEscalationRule;
use App\Models\ApiClient;
use App\Models\AppointmentType;
use App\Models\FormTemplate;
use App\Models\Location;
use App\Models\Organization;
use App\Models\OrganizationSettings;
use App\Models\Provider;
use App\Models\ScheduleTemplate;
use Illuminate\Support\Collection;

/**
 * What a clinic does before it sees patients, in order: one definition, read two ways. A clinic sees its
 * own steps on the Settings home, each with where to do it; the platform console sees how far every
 * clinic got. Each step is one query that answers for any number of clinics at once (the clinics that
 * have done it), so a page of fifty clinics costs the same few queries as one.
 */
final class SetupChecklist
{
    /** @return array<string, array{label: string, route: string, done: \Closure(list<int>): Collection<int, int>}> */
    private static function steps(): array
    {
        $whichOf = fn (string $model, ?\Closure $where = null) => fn (array $clinics) => $model::query()->whereIn('organization_id', $clinics)
            ->when($where, $where)->distinct()->pluck('organization_id');

        return [
            'profile' => ['label' => 'Add the legal name and NPI', 'route' => 'settings.profile',
                'done' => fn (array $clinics) => Organization::whereIn('id', $clinics)->where('legal_name', '<>', '')->where('npi', '<>', '')->pluck('id')],
            'location' => ['label' => 'Add a location with its address and phone', 'route' => 'settings.locations.index',
                'done' => $whichOf(Location::class, fn ($q) => $q->where('is_active', true)->whereNotNull('address_line1')->whereNotNull('phone'))],
            'providers' => ['label' => 'Add your providers', 'route' => 'providers.index',
                'done' => $whichOf(Provider::class, fn ($q) => $q->where('is_active', true))],
            'hours' => ['label' => 'Set their working hours', 'route' => 'schedules.index', 'done' => $whichOf(ScheduleTemplate::class)],
            'visit-types' => ['label' => clinic_words('Choose the :visits you offer'), 'route' => 'settings.visit-types.index',
                'done' => $whichOf(AppointmentType::class, fn ($q) => $q->where('is_active', true))],
            'forms' => ['label' => clinic_words('Put your own words in the intake forms :people sign'), 'route' => 'settings.forms.index',
                'done' => $whichOf(FormTemplate::class, fn ($q) => $q->ownForms()->offered())],
            'crisis-rules' => ['label' => 'Have a clinician approve the crisis rules', 'route' => 'settings.pulse-safety.index',
                'done' => fn (array $clinics) => AgentEscalationRule::clinicsWithCrisisRulesApproved($clinics)],
            'crisis-phone' => ['label' => 'Choose who is texted in a crisis', 'route' => 'settings.crisis-alerts',
                'done' => $whichOf(OrganizationSettings::class, fn ($q) => $q->whereNotNull('urgent_alert_phone'))],
            'pulse' => ['label' => 'Connect Pulse to your phone line', 'route' => 'settings.pulse',
                'done' => $whichOf(ApiClient::class, fn ($q) => $q->where('is_active', true)->whereNotNull('last_used_at'))],
        ];
    }

    /** @return list<array{label: string, done: bool, route: string}> the current clinic's steps, each with where to do it */
    public static function forCurrentClinic(): array
    {
        return array_map(fn (array $step) => ['label' => $step['label'], 'done' => $step['done'], 'route' => route($step['route'])], self::forClinic(tenant_id()));
    }

    /** @return list<array{key: string, label: string, done: bool, route: string}> one clinic's steps */
    public static function forClinic(int $clinicId): array
    {
        return collect(self::steps())->map(fn (array $step, string $key) => [
            'key' => $key, 'label' => $step['label'], 'route' => $step['route'], 'done' => $step['done']([$clinicId])->contains($clinicId),
        ])->values()->all();
    }

    /**
     * How far each of these clinics got: one query per step, whatever their number.
     *
     * @param  list<int>  $clinicIds
     * @return array<int, array{done: int, of: int}>
     */
    public static function progress(array $clinicIds): array
    {
        $steps = self::steps();
        $done = collect($steps)->flatMap(fn (array $step) => $step['done']($clinicIds))->countBy();

        return collect($clinicIds)->mapWithKeys(fn (int $id) => [$id => ['done' => $done[$id] ?? 0, 'of' => count($steps)]])->all();
    }
}
