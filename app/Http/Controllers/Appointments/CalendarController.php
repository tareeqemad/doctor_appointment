<?php

namespace App\Http\Controllers\Appointments;

use App\Actions\Notes\NoteAuthor;
use App\Enums\AllowedVisitMode;
use App\Enums\AppointmentStatus;
use App\Enums\Attendance;
use App\Enums\CancellationParty;
use App\Enums\VisitMode;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\AppointmentAttendee;
use App\Models\AppointmentType;
use App\Models\Location;
use App\Models\OrganizationSettings;
use App\Models\Patient;
use App\Models\PatientForm;
use App\Models\Provider;
use App\Models\ScheduleTemplateBlock;
use App\Services\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Appointments → Calendar at one location, in the location's own time. Two views of the same grid:
 *  - day:  one column per provider who works there (a front desk's view);
 *  - week: one provider, a column per day, Sunday first (a therapist's own week).
 * The date, view, provider and location are in the URL (no patient data).
 */
class CalendarController extends Controller
{
    private const VIEWS = ['day', 'week'];

    public function __invoke(Request $request, AvailabilityService $availability): Response
    {
        $locations = Location::where('is_active', true)->orderBy('name')->get();
        $location = $locations->firstWhere('ulid', $request->query('location')) ?? $locations->first();
        abort_if($location === null, 404, 'Add a location first (Settings → Locations).');

        $today = CarbonImmutable::now($location->timezone)->startOfDay();
        $date = rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d', (string) $request->query('date'), $location->timezone), $today, report: false) ?: $today;

        $providers = Provider::query()
            ->where('is_active', true)
            ->whereHas('locations', fn (Builder $q) => $q->whereKey($location->id))
            ->orderBy('last_name')
            ->get();

        $view = in_array($request->query('view'), self::VIEWS, true) ? $request->query('view') : 'day';
        // the week is one provider's: the one asked for, else the signed-in provider, else the first
        $provider = $providers->firstWhere('ulid', $request->query('provider'))
            ?? $providers->firstWhere('id', $request->user()->provider?->id)
            ?? $providers->first();

        $days = $view === 'week'
            ? collect(range(0, 6))->map(fn (int $i) => $date->startOfWeek(CarbonImmutable::SUNDAY)->addDays($i))
            : collect([$date]);
        $shown = $view === 'week' ? collect([$provider])->filter() : $providers;

        $appointments = Appointment::query()
            ->with('patient.primaryPhone', 'patientGroup.members', 'attendees.patient', 'appointmentType', 'series.appointments:id,appointment_series_id,starts_at', 'note:id,appointment_id,signed_at')
            ->where('location_id', $location->id)
            ->whereIn('provider_id', $shown->pluck('id'))
            ->where('starts_at', '>=', $days->first()->utc())
            ->where('starts_at', '<', $days->last()->addDay()->utc())
            ->orderBy('starts_at')
            ->get();

        $local = fn ($time) => CarbonImmutable::instance($time)->setTimezone($location->timezone);
        $columnOf = fn (Appointment $appointment) => $view === 'week'
            ? $local($appointment->starts_at)->toDateString()
            : $providers->firstWhere('id', $appointment->provider_id)->ulid;

        // where each held visit's note stands, for whoever writes notes: signed, a draft, or still to write
        $writesNotes = $request->user()->can('notes.write');
        $notesFrom = OrganizationSettings::current()->notes_from;
        $noteOf = fn (Appointment $visit) => match (true) {
            ! $writesNotes => null,
            $visit->note?->signed_at !== null => 'signed',
            $visit->note !== null => 'draft',
            NoteAuthor::isHeld($visit) && $visit->starts_at->gte($notesFrom) => 'due',
            default => null,
        };

        // forms the people still have to fill in (one query for all shown), said on their sessions ahead
        $formsWaiting = PatientForm::open()->whereIn('patient_id', $appointments->flatMap->attendees->pluck('patient_id')->unique())
            ->toBase()->selectRaw('patient_id, count(*) as waiting')->groupBy('patient_id')->pluck('waiting', 'patient_id');
        $formsOf = fn (Appointment $visit) => in_array($visit->status, AppointmentStatus::stillToCome(), true)
            ? $visit->attendees->filter(fn (AppointmentAttendee $person) => $formsWaiting->has($person->patient_id))
                ->map(fn (AppointmentAttendee $person) => ['name' => $person->patient->first_name, 'count' => (int) $formsWaiting[$person->patient_id]])->values()
            : collect();

        $step = $view === 'week' ? 'addWeek' : 'addDay';
        $back = $view === 'week' ? 'subWeek' : 'subDay';

        return Inertia::render('appointments/Calendar', [
            'view' => $view,
            'day' => [
                'date' => $date->toDateString(),
                'label' => $view === 'week' ? $this->weekLabel($days->first(), $days->last()) : $date->format('l, F j, Y'),
                'is_today' => $days->contains(fn (CarbonImmutable $day) => $day->equalTo($today)),
                'previous' => $date->{$back}()->toDateString(),
                'next' => $date->{$step}()->toDateString(),
                'today' => $today->toDateString(),
            ],
            'location' => $location->only('ulid', 'name', 'timezone'),
            'locations' => $locations->map(fn (Location $l) => ['value' => $l->ulid, 'label' => $l->name]),
            'providers' => $providers->map(fn (Provider $p) => ['ulid' => $p->ulid, 'name' => $p->display_name]),
            // a session held with others: each person came or didn't
            'attendanceChoices' => collect([Attendance::Attended, Attendance::Absent])->map(fn (Attendance $a) => ['value' => $a->value, 'label' => $a->label()]),
            'provider' => $provider?->ulid,
            'columns' => $view === 'week'
                ? $this->dayColumns($provider, $days, $location, $today, $availability)
                : $this->providerColumns($providers, $date, $location, $availability),
            'appointments' => $appointments->map(fn (Appointment $appointment) => [
                'ulid' => $appointment->ulid,
                'column' => $columnOf($appointment),
                'provider' => $providers->firstWhere('id', $appointment->provider_id)->ulid,
                'date' => $local($appointment->starts_at)->toDateString(),
                'date_label' => $local($appointment->starts_at)->format('l, F j'),
                'start' => $local($appointment->starts_at)->format('H:i'),
                'end' => $local($appointment->ends_at)->format('H:i'),
                'time' => $local($appointment->starts_at)->format('g:i').'–'.$local($appointment->ends_at)->format('g:i A'),
                'patient' => $appointment->shownAs()['name'],
                // privacy mode shows these instead of the name (the screen may be seen by others)
                'initials' => $appointment->shownAs()['initials'],
                'together' => $appointment->patientGroup?->kind->label(),   // a couple or family session
                'group_ulid' => $appointment->patientGroup?->ulid,
                // who is in it, and whether they came (a held session with others marks each person)
                'people' => $appointment->patientGroup ? $appointment->attendees->map(fn (AppointmentAttendee $person) => [
                    'ulid' => $person->patient->ulid,
                    'name' => $person->patient->full_name,
                    'attendance' => $person->attendance->value,
                ])->sortBy('name')->values() : null,
                'forms_waiting' => $formsOf($appointment),
                'patient_detail' => patient_id_line($appointment->patient),
                'patient_ulid' => $appointment->patient->ulid,
                'type' => $appointment->appointmentType->name,
                'color' => $appointment->appointmentType->color,
                'visit_mode' => $appointment->visit_mode->label(),
                'is_telehealth' => $appointment->visit_mode === VisitMode::Telehealth,
                'phone' => $appointment->patient->primaryPhone?->formatted,
                'starts_at' => $appointment->starts_at->toIso8601String(),
                'telehealth_url' => $appointment->setRelation('provider', $providers->firstWhere('id', $appointment->provider_id))->videoUrl(),
                'video_url' => $appointment->video_url,   // its own link, changed here (empty: the provider's room)
                'can_change_video_link' => $appointment->visit_mode === VisitMode::Telehealth && $appointment->ends_at->isFuture() && ! in_array($appointment->status, [AppointmentStatus::Cancelled, AppointmentStatus::NoShow, AppointmentStatus::Expired], true),
                'is_new_patient' => $appointment->is_new_patient,
                'booked_by' => $appointment->booked_by_type->label(),
                'series' => $appointment->series ? [
                    'label' => match ($appointment->series->repeat_every_weeks) {
                        1 => 'Weekly',
                        default => "Every {$appointment->series->repeat_every_weeks} weeks",
                    }.clinic_words(' · :visit ').($appointment->series->appointments->search(fn (Appointment $a) => $a->id === $appointment->id) + 1).' of '.$appointment->series->appointments->count(),
                    'is_stopped' => $appointment->series->ended_at !== null,
                ] : null,
                'status' => badge($appointment->status),
                'is_active' => in_array($appointment->status, AppointmentStatus::blocking(), true) || $appointment->status === AppointmentStatus::Completed,
                'next' => collect($appointment->status->nextStatuses())->map(fn (AppointmentStatus $s) => ['value' => $s->value, 'label' => $s->label()]),
                // what "Move" starts from: the same visit, another time (MoveAppointment)
                'type_code' => $appointment->appointmentType->code,
                'visit_mode_value' => $appointment->visit_mode->value,
                'can_move' => in_array($appointment->status, AppointmentStatus::stillToCome(), true) && $appointment->starts_at->isFuture(),
                'note' => $noteOf($appointment),
            ]),
            'types' => fn () => AppointmentType::query()->with('providers:id,ulid')->where('is_active', true)->orderBy('name')->get()
                ->map(fn (AppointmentType $type) => [
                    'value' => $type->code,
                    'label' => "{$type->name} · {$type->default_duration_minutes} min",
                    'audience' => $type->audience->value,   // a session alone, or a couple's or family's
                    'category' => $type->category->value,   // a regular session (follow_up) is what a booking starts on
                    'providers' => $type->providers->pluck('ulid'),   // who offers it
                    'modes' => $type->allowed_visit_mode === AllowedVisitMode::Either ? enum_options(VisitMode::class) : [['value' => $type->allowed_visit_mode->value, 'label' => $type->allowed_visit_mode->label()]],
                ]),
            'cancellationReasons' => fn () => constants('cancellation_reasons'),
            'cancelledBy' => enum_options(CancellationParty::class),
            'canBook' => $request->user()->can('appointments.book'),
            // a therapist booking: their own sessions by default (the front desk picks)
            'me' => $request->user()->provider?->ulid,
            'lateCancel' => ['hours' => OrganizationSettings::current()->late_cancel_hours, 'policy' => OrganizationSettings::current()->late_cancel_policy],
            // "Book visit" from a chart or the inbox: the booking opens with this client picked
            'bookFor' => $this->bookFor($request),
        ]);
    }

    /**
     * Day view: a column per provider.
     *
     * @param  Collection<int, Provider>  $providers
     * @return Collection<int, array<string, mixed>>
     */
    private function providerColumns(Collection $providers, CarbonImmutable $day, Location $location, AvailabilityService $availability): Collection
    {
        $blocks = $availability->workingBlocks($providers, $location, $day);

        return $providers->map(fn (Provider $provider) => [
            'key' => $provider->ulid,
            'title' => $provider->display_name,
            'mark' => mb_strtoupper(mb_substr($provider->first_name, 0, 1).mb_substr($provider->last_name, 0, 1)),
            'color' => $provider->color,
            'provider' => $provider->ulid,
            'date' => $day->toDateString(),
            'is_today' => false,
            'blocks' => $this->blocks($blocks[$provider->id]),
        ])->values();
    }

    /**
     * Week view: a column per day for one provider. A weekend day shows only when they work it or
     * something is booked on it; so a Monday–Friday therapist sees five wide days.
     *
     * @param  Collection<int, CarbonImmutable>  $days
     * @return Collection<int, array<string, mixed>>
     */
    private function dayColumns(?Provider $provider, Collection $days, Location $location, CarbonImmutable $today, AvailabilityService $availability): Collection
    {
        if ($provider === null) {
            return collect();
        }

        $booked = Appointment::query()
            ->where('provider_id', $provider->id)
            ->where('location_id', $location->id)
            ->where('starts_at', '>=', $days->first()->utc())
            ->where('starts_at', '<', $days->last()->addDay()->utc())
            ->whereIn('status', [...AppointmentStatus::blocking(), AppointmentStatus::Completed])
            ->pluck('starts_at')
            ->map(fn ($time) => CarbonImmutable::instance($time)->setTimezone($location->timezone)->toDateString());

        return $days
            ->map(fn (CarbonImmutable $day) => [
                'key' => $day->toDateString(),
                'title' => $day->format('D j'),
                'mark' => null,
                'color' => null,
                'provider' => $provider->ulid,
                'date' => $day->toDateString(),
                'is_today' => $day->equalTo($today),
                'is_weekend' => $day->isWeekend(),
                'blocks' => $this->blocks($availability->workingBlocks(collect([$provider]), $location, $day)[$provider->id]),
            ])
            ->reject(fn (array $column) => $column['is_weekend'] && $column['blocks']->isEmpty() && ! $booked->contains($column['date']))
            ->map(fn (array $column) => collect($column)->except('is_weekend')->all())
            ->values();
    }

    /**
     * @param  Collection<int, ScheduleTemplateBlock>  $blocks
     * @return Collection<int, array{start: string, end: string, type: string, label: ?string}>
     */
    private function blocks(Collection $blocks): Collection
    {
        return $blocks->map(fn (ScheduleTemplateBlock $block) => [
            'start' => substr($block->start_time, 0, 5),
            'end' => substr($block->end_time, 0, 5),
            'type' => $block->block_type->value,
            'label' => $block->label,
        ])->values();
    }

    /** "Nov 29 – Dec 5, 2026", or "Dec 6 – 12, 2026" within one month. */
    private function weekLabel(CarbonImmutable $from, CarbonImmutable $to): string
    {
        return $from->month === $to->month
            ? $from->format('M j').' – '.$to->format('j, Y')
            : $from->format('M j').' – '.$to->format('M j, Y');
    }

    /** @return array{ulid: string, name: string, detail: string, provider: ?string, type: ?string}|null the client, their provider and their usual visit (their latest) */
    private function bookFor(Request $request): ?array
    {
        $client = $request->user()->can('appointments.book') && $request->filled('book')
            ? Patient::with('primaryProvider', 'latestVisit.appointmentType', 'patientGroups.members', 'patientGroups.latestSession.appointmentType')->where('ulid', (string) $request->query('book'))->first()
            : null;

        // from a couple's or family's card: that group comes picked (the page keeps it only if they're in it)
        return $client ? [...$client->forBooking(), 'group' => (string) $request->query('together')] : null;
    }
}
