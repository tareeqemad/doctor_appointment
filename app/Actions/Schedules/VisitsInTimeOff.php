<?php

namespace App\Actions\Schedules;

use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\LocationClosure;
use App\Models\Provider;
use App\Models\ProviderAbsence;
use App\Models\Task;
use App\Models\WorkQueue;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The booked visits a closure or a provider's time off falls on (confirmed, or waiting for approval):
 * listed on the Time off page, whenever they were booked, and, when the clinic asks, each handed to
 * the front desk as a call-back task to move it ("Text times" from there). Time off never cancels a
 * visit on its own.
 */
class VisitsInTimeOff
{
    /** @return Collection<int, Appointment> the provider's visits between the two moments, soonest first */
    public function forAbsence(Provider $provider, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return $this->booked()->where('provider_id', $provider->id)->where('starts_at', '<', $to)->where('ends_at', '>', $from)->get();
    }

    /**
     * The visits on those days at the location, or at every open location (each in its own time zone).
     *
     * @return Collection<int, Appointment>
     */
    public function forClosure(?Location $location, string $firstDay, string $lastDay): Collection
    {
        $sites = $location ? collect([$location]) : Location::where('is_active', true)->get();

        return $this->booked()
            ->where(fn (Builder $q) => $sites->each(fn (Location $site) => $q->orWhere(fn (Builder $q) => $q
                ->where('location_id', $site->id)
                ->where('starts_at', '>=', CarbonImmutable::parse($firstDay, $site->timezone)->startOfDay()->utc())
                ->where('starts_at', '<', CarbonImmutable::parse($lastDay, $site->timezone)->addDay()->startOfDay()->utc()))))
            ->get();
    }

    /**
     * Every booked visit on upcoming time off, soonest first, with why ("Office closed: Thanksgiving",
     * "Dana Hart is off"). Upcoming time off is a short list, so this stays a few queries.
     *
     * @return \Illuminate\Support\Collection<int, array{visit: Appointment, why: string}>
     */
    public function upcoming(): \Illuminate\Support\Collection
    {
        $onClosures = LocationClosure::with('location')->where('ends_on', '>=', now()->subDay()->toDateString())->get()
            ->flatMap(fn (LocationClosure $closure) => $this->forClosure($closure->location, $closure->starts_on->toDateString(), $closure->ends_on->toDateString())
                ->map(fn (Appointment $visit) => ['visit' => $visit, 'why' => "office closed: {$closure->name}"]));
        $onAbsences = ProviderAbsence::with('provider')->where('ends_at', '>', now())->get()
            ->flatMap(fn (ProviderAbsence $absence) => $this->forAbsence($absence->provider, CarbonImmutable::instance($absence->starts_at), CarbonImmutable::instance($absence->ends_at))
                ->map(fn (Appointment $visit) => ['visit' => $visit, 'why' => "{$absence->provider->first_name} {$absence->provider->last_name} is off"]));

        return $onClosures->concat($onAbsences)->unique(fn (array $hit) => $hit['visit']->id)->sortBy(fn (array $hit) => $hit['visit']->starts_at)->values();
    }

    /**
     * Each visit gets a call-back task in the inbox to move it, unless one is already open.
     *
     * @param  \Illuminate\Support\Collection<int, array{visit: Appointment, why: string}>  $hits
     * @return int how many were handed over
     */
    public function askToMove(\Illuminate\Support\Collection $hits): int
    {
        $asked = 0;
        foreach ($hits as ['visit' => $visit, 'why' => $why]) {
            if ($this->isAskedToMove($visit)) {
                continue;
            }

            Task::create([
                'organization_id' => $visit->organization_id,
                'task_type' => TaskType::Callback,
                'work_queue_id' => WorkQueue::frontDesk($visit->organization_id)->id,
                'patient_id' => $visit->patient_id,
                'appointment_id' => $visit->id,
                'title' => "Move their visit {$visit->starts_at->setTimezone($visit->location->timezone)->format('D, M j g:i A')}: {$why}",
                'status' => TaskStatus::Open,
                'priority' => TaskPriority::High,
                'due_at' => now(),
                'created_by_type' => Actor::Staff,
            ]);
            $asked++;
        }

        return $asked;
    }

    /** A call-back about this visit is already open (handed over before, or for another reason). */
    public function isAskedToMove(Appointment $visit): bool
    {
        return Task::where('appointment_id', $visit->id)->where('task_type', TaskType::Callback)->open()->exists();
    }

    /** @return Builder<Appointment> */
    private function booked(): Builder
    {
        return Appointment::query()
            ->with('patient', 'provider', 'location')
            ->whereIn('status', [AppointmentStatus::Confirmed, AppointmentStatus::Requested])
            ->where('starts_at', '>', now())
            ->orderBy('starts_at');
    }
}
