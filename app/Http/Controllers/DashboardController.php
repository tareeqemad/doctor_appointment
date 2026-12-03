<?php

namespace App\Http\Controllers;

use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Enums\Permission;
use App\Enums\VisitMode;
use App\Models\Appointment;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\ScheduleTemplate;
use App\Models\User;
use App\Services\SmsService;
use App\Support\WaitingWork;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The clinic's day at a glance: today's numbers against last week, visits per day (by staff and
 * by Pulse), today's schedule and what Pulse booked next. Times are in the clinic's time zone;
 * every bound goes to the database in UTC (the query builder drops the time zone of a date).
 */
class DashboardController extends Controller
{
    /** Weekdays shown before and after today in the visits chart. */
    private const PAST_DAYS = 14;

    private const FUTURE_DAYS = 7;

    private const TREND_DAYS = 12;

    public function __invoke(WaitingWork $waiting): Response
    {
        $timezone = Organization::findOrFail(tenant_id())->timezone;
        $now = CarbonImmutable::now($timezone);
        $today = $now->startOfDay();

        $perDay = $this->visitsPerDay($today->subDays(self::PAST_DAYS + 6), $today->addDays(self::FUTURE_DAYS + 1), $timezone);
        $days = $this->weekdays($today->subDays(self::PAST_DAYS), $today->addDays(self::FUTURE_DAYS));
        $trendDays = $this->weekdays($today->subDays(self::TREND_DAYS + 6), $today)->slice(-self::TREND_DAYS);

        $todaysVisits = $perDay->get($today->toDateString());
        $sameDayLastWeek = $perDay->get($today->subWeek()->toDateString());

        return Inertia::render('Dashboard', [
            'today' => $now->format('l, F j'),
            'welcome' => $this->welcome(request()->user()),
            'needs' => $this->needs($waiting),
            'kpis' => [
                [
                    'label' => clinic_words(':Visits today'),
                    'value' => $todaysVisits['total'] ?? 0,
                    'delta' => ['value' => ($todaysVisits['total'] ?? 0) - ($sameDayLastWeek['total'] ?? 0), 'period' => 'vs last '.$now->format('l'), 'upIsGood' => true],
                    'trend' => $trendDays->map(fn (CarbonImmutable $day) => $perDay->get($day->toDateString())['total'] ?? 0)->values(),
                    'trendLabel' => clinic_words(':Visits per weekday, last ').self::TREND_DAYS.' weekdays',
                    'hint' => $this->stillToComeToday($now, $today, $todaysVisits['total'] ?? 0),
                ],
                [
                    'label' => 'In the clinic now',
                    'value' => Appointment::where('status', AppointmentStatus::CheckedIn)->count(),
                    'hint' => 'Checked in, not yet seen',
                ],
                $this->pulseThisWeek($now, $perDay, $trendDays),
                $this->noShowRate($now),
            ],
            'visits' => [
                'labels' => $days->map(fn (CarbonImmutable $day) => $day->isSameDay($today) ? 'Today' : $day->format('D j'))->values(),
                'series' => [
                    ['name' => 'Booked by staff', 'values' => $days->map(fn (CarbonImmutable $day) => $perDay->get($day->toDateString())['staff'] ?? 0)->values()],
                    ['name' => 'Booked by Pulse', 'values' => $days->map(fn (CarbonImmutable $day) => $perDay->get($day->toDateString())['agent'] ?? 0)->values()],
                ],
            ],
            'schedule' => $this->schedule($today, $timezone),
            'canOpenCharts' => request()->user()->can('patients.view'),
            'pulse_bookings' => $this->latestPulseBookings($timezone),
        ]);
    }

    /**
     * A new clinic's first steps, for whoever runs it: each ticks itself off once it is done, and the
     * card goes away when all are. A step about their own sessions (the video room) is there only when
     * they see clients themselves.
     *
     * @return array{name: string, steps: list<array{key: string, label: string, detail: string, url: string, done: bool}>}|null
     */
    private function welcome(User $user): ?array
    {
        if (! $user->can(Permission::SettingsManage->value)) {
            return null;
        }

        $provider = $user->provider;
        $steps = collect([
            $provider ? [
                'key' => 'video', 'label' => 'Add your video room link', 'detail' => clinic_words(':People join their online :visits from it (Doxy.me, Zoom…).'),
                'url' => route('providers.index'), 'done' => filled($provider->telehealth_url),
            ] : null,
            [
                'key' => 'hours', 'label' => $provider ? 'Check your working hours' : 'Set the working hours', 'detail' => clinic_words('The times :people and Pulse can book.'),
                'url' => route('schedules.index'), 'done' => ScheduleTemplate::query()->when($provider, fn (Builder $query) => $query->where('provider_id', $provider->id))->exists(),
            ],
            [
                'key' => 'client', 'label' => clinic_words('Add your first :person'), 'detail' => 'Their details and how to reach them.',
                'url' => route('patients.index'), 'done' => Patient::query()->exists(),
            ],
            [
                'key' => 'session', 'label' => clinic_words('Book your first :visit'), 'detail' => SmsService::canText(tenant_id()) ? 'From the calendar: they get a text with the time and the link.' : "From the calendar. Texting isn't on yet, so you tell them the time.",
                'url' => route('appointments.calendar'), 'done' => Appointment::query()->exists(),
            ],
        ])->filter()->values();

        if ($steps->every(fn (array $step) => $step['done'])) {
            return null;
        }

        return ['name' => $provider?->first_name ?? Str::before($user->name, ' '), 'steps' => $steps->all()];
    }

    /**
     * "Needs you": what is waiting for this person, most pressing first, each a link to where it's done.
     * Only what there is (an empty list reads as "all caught up").
     *
     * @return list<array{key: string, count: int, label: string, detail: ?string, url: string, tone: string, icon: string}>
     */
    private function needs(WaitingWork $waiting): array
    {
        $counts = $waiting->counts();

        return collect([
            ['key' => 'urgent', 'label' => 'in crisis, call now', 'url' => route('inbox', ['tab' => 'urgent']), 'tone' => 'danger', 'icon' => 'ti-urgent'],
            ['key' => 'callbacks', 'label' => 'calls to return', 'url' => route('inbox', ['tab' => 'callbacks']), 'tone' => 'primary', 'icon' => 'ti-phone-call'],
            ['key' => 'approvals', 'label' => clinic_words(':visit requests to answer'), 'url' => route('inbox', ['tab' => 'approvals']), 'tone' => 'warning', 'icon' => 'ti-calendar-time'],
            ['key' => 'notes', 'label' => 'notes to write', 'url' => route('notes.index'), 'tone' => $counts['notes_overdue'] ? 'warning' : 'primary', 'icon' => 'ti-notes',
                'detail' => $counts['notes_overdue'] ? "{$counts['notes_overdue']} overdue" : null],
        ])
            ->map(fn (array $item) => ['count' => $counts[$item['key']], 'detail' => null, ...$item])
            ->filter(fn (array $item) => $item['count'] > 0)
            ->values()
            ->all();
    }

    /** How many of today's are still to come, said only once some are behind (with none yet, it's the number above). */
    private function stillToComeToday(CarbonImmutable $now, CarbonImmutable $today, int $total): ?string
    {
        $ahead = $this->scheduled()->whereBetween('starts_at', [$now->utc(), $today->endOfDay()->utc()])->count();

        return $ahead < $total ? "{$ahead} still to come" : null;
    }

    /** Appointments that take a slot or happened: everything except cancelled and expired. */
    private function scheduled(): Builder
    {
        return Appointment::query()->whereNotIn('status', [AppointmentStatus::Cancelled, AppointmentStatus::Expired]);
    }

    /** @return Collection<string, array{total: int, staff: int, agent: int}> keyed by clinic-local date */
    private function visitsPerDay(CarbonImmutable $from, CarbonImmutable $to, string $timezone): Collection
    {
        return $this->scheduled()
            ->whereBetween('starts_at', [$from->utc(), $to->utc()])
            ->selectRaw('(starts_at AT TIME ZONE ?)::date AS day, booked_by_type, COUNT(*) AS visits', [$timezone])
            ->groupBy('day', 'booked_by_type')
            ->toBase()
            ->get()
            ->groupBy('day')
            ->map(fn (Collection $rows) => [
                'total' => (int) $rows->sum('visits'),
                'agent' => (int) $rows->where('booked_by_type', Actor::Agent->value)->sum('visits'),
                'staff' => (int) $rows->where('booked_by_type', '<>', Actor::Agent->value)->sum('visits'),
            ]);
    }

    /** @return Collection<int, CarbonImmutable> */
    private function weekdays(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $days = collect();
        for ($day = $from; $day->lte($to); $day = $day->addDay()) {
            if (! $day->isWeekend()) {
                $days->push($day);
            }
        }

        return $days;
    }

    /**
     * Visits Pulse booked this week so far, against the same days last week.
     *
     * @param  Collection<string, array{total: int, staff: int, agent: int}>  $perDay
     * @param  Collection<int, CarbonImmutable>  $trendDays
     * @return array<string, mixed>
     */
    private function pulseThisWeek(CarbonImmutable $now, Collection $perDay, Collection $trendDays): array
    {
        $count = fn (CarbonImmutable $from, CarbonImmutable $to) => $this->scheduled()
            ->where('booked_by_type', Actor::Agent)
            ->whereBetween('starts_at', [$from->utc(), $to->utc()])
            ->count();

        $weekStart = $now->startOfWeek();
        $thisWeek = $count($weekStart, $now->endOfDay());
        $lastWeek = $count($weekStart->subWeek(), $now->subWeek()->endOfDay());

        return [
            'label' => 'Booked by Pulse this week',
            'value' => $thisWeek,
            'delta' => ['value' => $thisWeek - $lastWeek, 'period' => 'vs same days last week', 'upIsGood' => true],
            'trend' => $trendDays->map(fn (CarbonImmutable $day) => $perDay->get($day->toDateString())['agent'] ?? 0)->values(),
            'trendLabel' => clinic_words(':Visits booked by Pulse per weekday'),
        ];
    }

    /**
     * Share of past visits in the last 30 days where the patient didn't come, against the 30 days before.
     *
     * @return array<string, mixed>
     */
    private function noShowRate(CarbonImmutable $now): array
    {
        $rate = function (CarbonImmutable $from, CarbonImmutable $to): float {
            $visits = Appointment::query()
                ->whereIn('status', [AppointmentStatus::Completed, AppointmentStatus::NoShow])
                ->whereBetween('starts_at', [$from->utc(), $to->utc()])
                ->selectRaw('COUNT(*) AS total, COUNT(*) FILTER (WHERE status = ?) AS missed', [AppointmentStatus::NoShow->value])
                ->toBase()
                ->first();

            return $visits->total > 0 ? round($visits->missed / $visits->total * 100, 1) : 0.0;
        };

        $current = $rate($now->subDays(30), $now);
        $previous = $rate($now->subDays(60), $now->subDays(30));

        return [
            'label' => 'No-show rate',
            'value' => "{$current}%",
            'delta' => ['value' => round($current - $previous, 1), 'unit' => ' pts', 'period' => 'vs previous 30 days', 'upIsGood' => false],
            'hint' => 'Last 30 days',
        ];
    }

    /** @return Collection<int, array<string, mixed>> today's appointments in time order */
    private function schedule(CarbonImmutable $today, string $timezone): Collection
    {
        return Appointment::query()
            ->whereBetween('starts_at', [$today->utc(), $today->endOfDay()->utc()])
            ->with('patient', 'patientGroup.members', 'provider', 'appointmentType')
            ->orderBy('starts_at')
            ->get()
            ->map(fn (Appointment $appointment) => [
                'ulid' => $appointment->ulid,
                'patient_ulid' => $appointment->patient->ulid,
                'time' => $appointment->starts_at->setTimezone($timezone)->format('g:i A'),
                'patient' => $appointment->shownAs()['name'],
                'initials' => $appointment->shownAs()['initials'],
                'mrn' => $appointment->patient->mrn,
                'type' => $appointment->appointmentType->name,
                'is_telehealth' => $appointment->visit_mode === VisitMode::Telehealth,
                'provider' => $appointment->provider->display_name,
                'provider_color' => $appointment->provider->color,
                'by_pulse' => $appointment->booked_by_type === Actor::Agent,
                'status' => badge($appointment->status),
            ]);
    }

    /** @return Collection<int, array<string, string>> */
    private function latestPulseBookings(string $timezone): Collection
    {
        return Appointment::query()
            ->where('booked_by_type', Actor::Agent)
            ->whereNotIn('status', [AppointmentStatus::Cancelled, AppointmentStatus::Expired])
            ->where('starts_at', '>=', now())
            ->with('patient', 'provider', 'appointmentType')
            ->orderBy('starts_at')
            ->limit(5)
            ->get()
            ->map(fn (Appointment $appointment) => [
                'patient' => $appointment->patient->full_name,
                'what' => "{$appointment->appointmentType->name} with {$appointment->provider->display_name}",
                'when' => $appointment->starts_at->setTimezone($timezone)->format('D, M j · g:i A'),
                'needs_approval' => $appointment->status === AppointmentStatus::Requested,
            ]);
    }
}
