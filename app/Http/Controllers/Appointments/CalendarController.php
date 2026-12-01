<?php

namespace App\Http\Controllers\Appointments;

use App\Enums\AllowedVisitMode;
use App\Enums\AppointmentStatus;
use App\Enums\CancellationParty;
use App\Enums\VisitMode;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\ClinicSettings;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Provider;
use App\Models\ScheduleTemplateBlock;
use App\Services\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Appointments → Calendar: one day at one location, a column per provider who works there.
 * Times are the location's own; the date and location are in the URL (no patient data).
 */
class CalendarController extends Controller
{
    public function __invoke(Request $request, AvailabilityService $availability): Response
    {
        $locations = Location::where('is_active', true)->orderBy('name')->get();
        $location = $locations->firstWhere('ulid', $request->query('location')) ?? $locations->first();
        abort_if($location === null, 404, 'Add a location first (Settings → Locations).');

        $today = CarbonImmutable::now($location->timezone)->startOfDay();
        $day = rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d', (string) $request->query('date'), $location->timezone), $today, report: false) ?: $today;

        $clinic = Organization::findOrFail(tenant_id());
        $providers = Provider::query()
            ->where('is_active', true)
            ->whereHas('locations', fn (Builder $q) => $q->whereKey($location->id))
            ->orderBy('last_name')
            ->get();

        $appointments = Appointment::query()
            ->with('patient', 'appointmentType', 'series.appointments:id,appointment_series_id,starts_at')
            ->where('location_id', $location->id)
            ->whereIn('provider_id', $providers->pluck('id'))
            ->where('starts_at', '>=', $day->utc())
            ->where('starts_at', '<', $day->addDay()->utc())
            ->orderBy('starts_at')
            ->get();

        $blocks = $availability->workingBlocks($providers, $location, $day);
        $local = fn ($time) => CarbonImmutable::instance($time)->setTimezone($location->timezone);

        return Inertia::render('appointments/Calendar', [
            'day' => [
                'date' => $day->toDateString(),
                'label' => $day->format('l, F j, Y'),
                'is_today' => $day->equalTo($today),
                'previous' => $day->subDay()->toDateString(),
                'next' => $day->addDay()->toDateString(),
                'today' => $today->toDateString(),
            ],
            'location' => $location->only('ulid', 'name', 'timezone'),
            'locations' => $locations->map(fn (Location $l) => ['value' => $l->ulid, 'label' => $l->name]),
            'providers' => $providers->map(fn (Provider $provider) => [
                'ulid' => $provider->ulid,
                'name' => trim("{$provider->first_name} {$provider->last_name}, {$provider->credential_suffix}", ', '),
                'initials' => mb_strtoupper(mb_substr($provider->first_name, 0, 1).mb_substr($provider->last_name, 0, 1)),
                'color' => $provider->color,
                'blocks' => $blocks[$provider->id]->map(fn (ScheduleTemplateBlock $block) => [
                    'start' => substr($block->start_time, 0, 5),
                    'end' => substr($block->end_time, 0, 5),
                    'type' => $block->block_type->value,
                    'label' => $block->label,
                ]),
            ]),
            'appointments' => $appointments->map(fn (Appointment $appointment) => [
                'ulid' => $appointment->ulid,
                'provider' => $providers->firstWhere('id', $appointment->provider_id)->ulid,
                'start' => $local($appointment->starts_at)->format('H:i'),
                'end' => $local($appointment->ends_at)->format('H:i'),
                'time' => $local($appointment->starts_at)->format('g:i').'–'.$local($appointment->ends_at)->format('g:i A'),
                'patient' => $appointment->patient->full_name,
                'patient_detail' => "DOB {$appointment->patient->date_of_birth->format('m/d/Y')} · MRN {$appointment->patient->mrn}",
                'type' => $appointment->appointmentType->name,
                'color' => $appointment->appointmentType->color,
                'visit_mode' => $appointment->visit_mode->label(),
                'starts_at' => $appointment->starts_at->toIso8601String(),
                'telehealth_url' => $appointment->visit_mode === VisitMode::Telehealth ? $providers->firstWhere('id', $appointment->provider_id)->telehealth_url : null,
                'is_new_patient' => $appointment->is_new_patient,
                'booked_by' => $appointment->booked_by_type->label(),
                'series' => $appointment->series ? [
                    'label' => match ($appointment->series->repeat_every_weeks) {
                        1 => 'Weekly',
                        default => "Every {$appointment->series->repeat_every_weeks} weeks",
                    }.' · visit '.($appointment->series->appointments->search(fn (Appointment $a) => $a->id === $appointment->id) + 1).' of '.$appointment->series->appointments->count(),
                    'is_stopped' => $appointment->series->ended_at !== null,
                ] : null,
                'status' => badge($appointment->status),
                'is_active' => in_array($appointment->status, AppointmentStatus::blocking(), true) || $appointment->status === AppointmentStatus::Completed,
                'next' => collect($appointment->status->nextStatuses())->map(fn (AppointmentStatus $s) => ['value' => $s->value, 'label' => $s->label()]),
                // what "Move" starts from: the same visit, another time (MoveAppointment)
                'type_code' => $appointment->appointmentType->code,
                'visit_mode_value' => $appointment->visit_mode->value,
                'can_move' => in_array($appointment->status, [AppointmentStatus::Confirmed, AppointmentStatus::Requested], true) && $appointment->starts_at->isFuture(),
            ]),
            'types' => fn () => AppointmentType::query()->where('is_active', true)->orderBy('name')->get()
                ->map(fn (AppointmentType $type) => [
                    'value' => $type->code,
                    'label' => "{$type->name} · {$type->default_duration_minutes} min",
                    'modes' => $type->allowed_visit_mode === AllowedVisitMode::Either ? enum_options(VisitMode::class) : [['value' => $type->allowed_visit_mode->value, 'label' => $type->allowed_visit_mode->label()]],
                ]),
            'cancellationReasons' => fn () => constants('cancellation_reasons'),
            'cancelledBy' => enum_options(CancellationParty::class),
            'canBook' => $request->user()->can('appointments.book'),
            'lateCancel' => ['hours' => ClinicSettings::current()->late_cancel_hours, 'policy' => ClinicSettings::current()->late_cancel_policy],
        ]);
    }
}
