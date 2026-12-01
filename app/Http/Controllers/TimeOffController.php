<?php

namespace App\Http\Controllers;

use App\Actions\Schedules\VisitsInTimeOff;
use App\Enums\TaskType;
use App\Http\Requests\Schedules\AbsenceRequest;
use App\Http\Requests\Schedules\ClosureRequest;
use App\Models\Location;
use App\Models\LocationClosure;
use App\Models\Organization;
use App\Models\Provider;
use App\Models\ProviderAbsence;
use App\Models\Task;
use App\Support\Scheduling\UsHolidays;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administration → Time off: the days the clinic is closed (each clinic its own: suggested US
 * holidays to pick from, and anything else) and each provider's time off. Patients can't book then
 * (AvailabilityService), requests don't count those days (BusinessClock), and visits already booked
 * then are listed here to be handed to the front desk to move.
 */
class TimeOffController extends Controller
{
    public function index(VisitsInTimeOff $visitsInTimeOff): Response
    {
        $zone = Organization::current()->timezone;
        $hits = $visitsInTimeOff->upcoming();
        $asked = Task::whereIn('appointment_id', $hits->map(fn (array $hit) => $hit['visit']->id))->where('task_type', TaskType::Callback)->open()->pluck('appointment_id')->flip();
        $year = (int) now($zone)->format('Y');
        $closedOn = LocationClosure::whereNull('location_id')->where('starts_on', '>=', "{$year}-01-01")->pluck('starts_on')->map->toDateString()->flip();

        return Inertia::render('time-off/Index', [
            'closures' => LocationClosure::with('location')->where('ends_on', '>=', now($zone)->toDateString())->orderBy('starts_on')->get()->map(fn (LocationClosure $closure) => [
                'ulid' => $closure->ulid,
                'name' => $closure->name,
                'starts_on' => $closure->starts_on->toDateString(),
                'ends_on' => $closure->ends_on->toDateString(),
                'when' => $this->days($closure->starts_on->toDateString(), $closure->ends_on->toDateString()),
                'location' => $closure->location?->ulid,
                'where' => $closure->location?->name ?? 'Every location',
            ]),
            'absences' => ProviderAbsence::with('provider')->where('ends_at', '>', now())->orderBy('starts_at')->get()->map(fn (ProviderAbsence $absence) => [
                'ulid' => $absence->ulid,
                'provider' => $absence->provider->ulid,
                'who' => "{$absence->provider->first_name} {$absence->provider->last_name}",
                'reason' => $absence->reason,
                ...$this->absenceTimes($absence, $absence->provider->timezone()),
            ]),
            'visits' => $hits->map(fn (array $hit) => [
                'ulid' => $hit['visit']->ulid,
                'who' => $hit['visit']->patient->full_name,
                'when' => $hit['visit']->starts_at->setTimezone($hit['visit']->location->timezone)->format('D, M j g:i A'),
                'with' => "{$hit['visit']->provider->first_name} {$hit['visit']->provider->last_name}",
                'why' => ucfirst($hit['why']),
                'is_request' => $hit['visit']->status->value === 'requested',
                'asked' => $asked->has($hit['visit']->id),
            ]),
            // US holidays to pick from, this year and next; the ones already closed are marked
            'holidays' => collect([$year, $year + 1])->mapWithKeys(fn (int $y) => [$y => collect(UsHolidays::for($y))
                ->filter(fn (array $day) => $day['date'] >= now($zone)->toDateString())
                ->map(fn (array $day) => [...$day, 'when' => $this->days($day['date'], $day['date']), 'added' => $closedOn->has($day['date'])])
                ->values()]),
            'providers' => Provider::where('is_active', true)->orderBy('last_name')->get()->map(fn (Provider $provider) => ['value' => $provider->ulid, 'label' => "{$provider->first_name} {$provider->last_name}", 'timezone' => $provider->timezone()]),
            'locations' => Location::where('is_active', true)->orderBy('name')->get()->map(fn (Location $location) => ['value' => $location->ulid, 'label' => $location->name]),
            'timezone' => $zone,
            'rollover' => $this->rollover($year, now($zone)),
        ]);
    }

    public function storeClosure(ClosureRequest $request): RedirectResponse
    {
        $closure = LocationClosure::create($request->closureAttributes());

        return back()->with('success', "{$closure->name} added: no bookings then.");
    }

    public function updateClosure(ClosureRequest $request, LocationClosure $closure): RedirectResponse
    {
        $closure->update($request->closureAttributes());

        return back()->with('success', "{$closure->name} saved.");
    }

    public function destroyClosure(LocationClosure $closure): RedirectResponse
    {
        $closure->delete();

        return back()->with('success', "{$closure->name} removed: those days can be booked again.");
    }

    /** Add the US holidays the clinic picked, closed at every location (one already there is skipped). */
    public function addHolidays(Request $request): RedirectResponse
    {
        $year = (int) $request->input('year');
        $offered = collect(UsHolidays::for($year))->keyBy('key');
        $input = $request->validate([
            'year' => ['required', 'integer', 'between:2000,2100'],
            'holidays' => ['required', 'array', 'min:1'],
            'holidays.*' => ['string', Rule::in($offered->keys())],
        ]);

        $added = collect($input['holidays'])->map(fn (string $key) => $offered[$key])
            ->reject(fn (array $day) => LocationClosure::whereNull('location_id')->where('starts_on', $day['date'])->exists())
            ->each(fn (array $day) => LocationClosure::create(['name' => $day['name'], 'starts_on' => $day['date'], 'ends_on' => $day['date'], 'location_id' => null]));

        return back()->with('success', $added->count() === 1 ? 'One holiday added.' : "{$added->count()} holidays added.");
    }

    public function storeAbsence(AbsenceRequest $request): RedirectResponse
    {
        [$from, $to] = $request->window();
        ProviderAbsence::create(['provider_id' => $request->provider()->id, 'starts_at' => $from, 'ends_at' => $to, 'reason' => $request->input('reason')]);

        return back()->with('success', "Time off added for {$request->provider()->first_name} {$request->provider()->last_name}: no bookings with them then.");
    }

    public function updateAbsence(AbsenceRequest $request, ProviderAbsence $absence): RedirectResponse
    {
        [$from, $to] = $request->window();
        $absence->update(['provider_id' => $request->provider()->id, 'starts_at' => $from, 'ends_at' => $to, 'reason' => $request->input('reason')]);

        return back()->with('success', 'Time off saved.');
    }

    public function destroyAbsence(ProviderAbsence $absence): RedirectResponse
    {
        $absence->delete();

        return back()->with('success', 'Time off removed: those times can be booked again.');
    }

    /** Hand every visit on time off that nobody is moving yet to the front desk, one call-back each. */
    public function moveVisits(VisitsInTimeOff $visitsInTimeOff): RedirectResponse
    {
        $asked = $visitsInTimeOff->askToMove($visitsInTimeOff->upcoming());

        return back()->with('success', $asked === 1 ? 'One visit is in the inbox to move.' : "{$asked} visits are in the inbox to move (Call back).");
    }

    /**
     * From October, while next year has no closures yet: the holidays the clinic closed this year, to
     * close again next year in one step (their dates move: Thanksgiving, Memorial Day).
     *
     * @return array{year: int, holidays: list<string>}|null
     */
    private function rollover(int $year, CarbonInterface $today): ?array
    {
        $nextYearClosed = LocationClosure::whereNull('location_id')->whereBetween('starts_on', [($year + 1).'-01-01', ($year + 1).'-12-31'])->exists();
        if ($today->month < 10 || $nextYearClosed) {
            return null;
        }

        $closedThisYear = LocationClosure::whereNull('location_id')->whereBetween('starts_on', ["{$year}-01-01", "{$year}-12-31"])->get()
            ->map(fn (LocationClosure $closure) => $closure->starts_on->toDateString().'|'.$closure->name);
        $keys = collect(UsHolidays::for($year))->filter(fn (array $day) => $closedThisYear->contains("{$day['date']}|{$day['name']}"))->pluck('key')->values();

        return $keys->isEmpty() ? null : ['year' => $year + 1, 'holidays' => $keys->all()];
    }

    /** "Thu, Nov 26", or "Mon, Dec 22 – Fri, Jan 2" */
    private function days(string $first, string $last): string
    {
        $format = fn (string $day) => date('D, M j', strtotime($day));

        return $first === $last ? $format($first) : "{$format($first)} – {$format($last)}";
    }

    /** @return array{starts_on: string, ends_on: string, all_day: bool, from: string, until: string, when: string} as the form and the list show it, in the provider's time */
    private function absenceTimes(ProviderAbsence $absence, string $zone): array
    {
        $from = $absence->starts_at->setTimezone($zone);
        $to = $absence->ends_at->setTimezone($zone);
        $allDay = $from->format('H:i') === '00:00' && $to->format('H:i') === '00:00';
        $lastDay = $allDay ? $to->copy()->subDay() : $to;

        return [
            'starts_on' => $from->toDateString(),
            'ends_on' => $lastDay->toDateString(),
            'all_day' => $allDay,
            'from' => $allDay ? '09:00' : $from->format('H:i'),
            'until' => $allDay ? '17:00' : $to->format('H:i'),
            'when' => $allDay
                ? $this->days($from->toDateString(), $lastDay->toDateString())
                : ($from->isSameDay($to) ? "{$from->format('D, M j g:i A')} – {$to->format('g:i A')}" : "{$from->format('D, M j g:i A')} – {$to->format('D, M j g:i A')}"),
        ];
    }
}
