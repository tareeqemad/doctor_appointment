<?php

namespace App\Services;

use App\Enums\Actor;
use App\Enums\AppointmentCategory;
use App\Enums\AppointmentStatus;
use App\Enums\BlockType;
use App\Enums\NewPatientPolicy;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\ClinicSettings;
use App\Models\Location;
use App\Models\LocationClosure;
use App\Models\Provider;
use App\Models\ProviderAbsence;
use App\Models\ScheduleTemplate;
use App\Models\ScheduleTemplateBlock;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * The times a visit type can be booked, computed on request from the clinic's setup (slots are never
 * stored, docs/DATABASE.md §5.3). The same answer serves the calendar, online booking and Pulse.
 *
 * Every time is worked out in the location's own time zone and returned in UTC, so a schedule of
 * "8:00 to 12:00" means 8:00 local in Phoenix (no daylight saving), New York or Honolulu, on both sides
 * of a daylight-saving change.
 *
 * A slot is offered when all of these hold:
 *  - the type is offered, the provider is active, bookable and offers the type, the location is open
 *    and the provider works there; a provider closed to new patients gets no new-patient visits
 *  - a schedule template is in force on that date (a date override replaces the regular week; a
 *    template repeating every n weeks counts weeks from its first week) and a block of it holds the
 *    whole visit: open; reserved for the type's category; a same-day hold on the day itself for a
 *    same-day visit, or for anyone once released; never a non-bookable block
 *  - the block lets this booker in (Pulse: can_agent_book on block and type; patients online:
 *    can_patient_book on block and type) and the location isn't closed that day
 *  - the provider is not away and, with the visit's buffers, the time doesn't run into their other
 *    visits (at any location) beyond the block's max_concurrent
 *  - for Pulse and patients: at least the type's notice ahead, and no further than its booking window
 */
class AvailabilityService
{
    /**
     * @param  Collection<int, Provider>|null  $providers  only these providers (default: every one who offers the type)
     * @return Collection<int, array{provider_id: int, location_id: int, starts_at: CarbonImmutable, ends_at: CarbonImmutable, concurrency_slot: int, block_type: BlockType}>
     *                                                                                                                                                                        ordered by time, then provider
     */
    public function slots(AppointmentType $type, CarbonInterface $from, CarbonInterface $to, Actor $bookedBy, ?Collection $providers = null, ?Location $location = null, ?Appointment $ignoring = null, ?CarbonImmutable $exactlyAt = null): Collection
    {
        if (! $type->is_active) {
            return collect();
        }

        $now = CarbonImmutable::now();
        $from = CarbonImmutable::instance($from)->utc();
        $to = CarbonImmutable::instance($to)->utc();

        // staff skip the notice and booking-window rules, never the past (a booking texts the patient a confirmation)
        $from = $from->max($now);
        if ($bookedBy !== Actor::Staff) {
            $from = $from->max($now->addMinutes($type->min_notice_minutes));
            $to = $to->min($now->addDays($type->max_days_ahead));
        }
        if ($from >= $to) {
            return collect();
        }

        $offering = $this->providersFor($type, $providers, $location);
        if ($offering->isEmpty()) {
            return collect();
        }

        $providerIds = $offering->pluck('id');
        $busy = $this->busyTimes($providerIds, $from, $to, $ignoring);
        $away = ProviderAbsence::whereIn('provider_id', $providerIds)->where('starts_at', '<', $to)->where('ends_at', '>', $from)->get()->groupBy('provider_id');
        $templates = ScheduleTemplate::with('blocks')->whereIn('provider_id', $providerIds)
            ->where('starts_on', '<=', $to->addDay()->toDateString())
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $from->subDay()->toDateString()))
            ->get()
            ->groupBy('provider_id');

        // One query for the closures of every location involved, not one per provider and location.
        $closuresByLocation = LocationClosure::query()
            ->where(fn ($q) => $q->whereNull('location_id')->orWhereIn('location_id', $offering->flatMap->locations->pluck('id')->unique()))
            ->where('starts_on', '<=', $to->addDay()->toDateString())
            ->where('ends_on', '>=', $from->subDay()->toDateString())
            ->get();

        $step = ClinicSettings::for($type->organization_id)->slot_step_minutes;   // the database allows only 5–60, so the loops below always advance
        $slots = collect();

        foreach ($offering as $provider) {
            foreach ($provider->locations as $site) {
                $closures = $closuresByLocation->filter(fn (LocationClosure $closure) => $closure->location_id === null || $closure->location_id === $site->id);

                foreach ($this->localDays($from, $to, $site->timezone) as $day) {
                    if ($closures->contains(fn (LocationClosure $closure) => $closure->starts_on->toDateString() <= $day->toDateString() && $closure->ends_on->toDateString() >= $day->toDateString())) {
                        continue;
                    }

                    foreach ($this->blocksOn($templates->get($provider->id, collect()), $site, $day) as $block) {
                        if (! $this->blockAccepts($block, $type, $bookedBy, $day, $now)) {
                            continue;
                        }

                        $blockStart = $day->setTimeFromTimeString($block->start_time);
                        $blockEnd = $day->setTimeFromTimeString($block->end_time);

                        foreach ($this->startsIn($blockStart, $blockEnd, $this->duration($type, $provider), $step, $exactlyAt) as $start) {
                            $end = $start->addMinutes($this->duration($type, $provider));
                            $startUtc = $start->utc();
                            $endUtc = $end->utc();

                            if ($startUtc < $from || $endUtc > $to || $this->isAway($away->get($provider->id), $startUtc, $endUtc)) {
                                continue;
                            }

                            $seat = $this->freeSeat($busy->get($provider->id, collect()), $startUtc->subMinutes($type->buffer_before_minutes), $endUtc->addMinutes($type->buffer_after_minutes), $block->max_concurrent);
                            if ($seat !== null) {
                                $slots->push([
                                    'provider_id' => $provider->id,
                                    'location_id' => $site->id,
                                    'starts_at' => $startUtc,
                                    'ends_at' => $endUtc,
                                    'concurrency_slot' => $seat,
                                    'block_type' => $block->block_type,
                                ]);
                            }
                        }
                    }
                }
            }
        }

        return $slots->sortBy([['starts_at', 'asc'], ['provider_id', 'asc']])->values();
    }

    /**
     * The start times a block offers for a visit of `$minutes`: every `$step` from its start; or, when
     * checking one booked time (whyNotOpen), that time alone if the visit fits in the block.
     *
     * @return iterable<int, CarbonImmutable> local times
     */
    private function startsIn(CarbonImmutable $blockStart, CarbonImmutable $blockEnd, int $minutes, int $step, ?CarbonImmutable $exactlyAt): iterable
    {
        if ($exactlyAt !== null) {
            $at = $exactlyAt->setTimezone($blockStart->timezone);
            if ($at->gte($blockStart) && $at->addMinutes($minutes)->lte($blockEnd)) {
                yield $at;
            }

            return;
        }

        for ($start = $blockStart; $start->addMinutes($minutes) <= $blockEnd; $start = $start->addMinutes($step)) {
            yield $start;
        }
    }

    /**
     * The blocks each provider works at a location on a local date, for drawing a day (the calendar).
     *
     * @param  Collection<int, Provider>  $providers
     * @return Collection<int, Collection<int, ScheduleTemplateBlock>> provider id => that day's blocks
     */
    public function workingBlocks(Collection $providers, Location $location, CarbonImmutable $day): Collection
    {
        $templates = ScheduleTemplate::with('blocks')
            ->whereIn('provider_id', $providers->pluck('id'))
            ->where('location_id', $location->id)
            ->where('starts_on', '<=', $day->toDateString())
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $day->toDateString()))
            ->get()
            ->groupBy('provider_id');

        return $providers->mapWithKeys(fn (Provider $provider) => [
            $provider->id => $this->blocksOn($templates->get($provider->id, collect()), $location, $day)->sortBy('start_time')->values(),
        ]);
    }

    /** @return Collection<int, Provider> with their open locations (only $location when given) */
    private function providersFor(AppointmentType $type, ?Collection $only, ?Location $location): Collection
    {
        return $type->providers()
            ->where('providers.is_active', true)
            ->where('providers.is_bookable', true)
            ->when($only, fn ($q) => $q->whereIn('providers.id', $only->pluck('id')))
            ->when($type->category === AppointmentCategory::NewPatient, fn ($q) => $q->where('new_patient_policy', '<>', NewPatientPolicy::Closed))
            ->with(['locations' => fn ($q) => $q->where('locations.is_active', true)->when($location, fn ($q) => $q->whereKey($location->id))])
            ->get()
            ->filter(fn (Provider $provider) => $provider->locations->isNotEmpty())
            ->values();
    }

    /**
     * Can this booked visit still happen at its time? Asked before a request is approved: since it was
     * made, the provider may have taken time off, the office closed, or the schedule changed. Null when
     * it can; else why not, in a few words. Staff rules (no notice or booking-window limits), and the
     * visit itself doesn't count as busy.
     */
    public function whyNotOpen(Appointment $visit): ?string
    {
        $visit->loadMissing('appointmentType', 'provider', 'location');
        $startsAt = CarbonImmutable::instance($visit->starts_at);
        // that exact time, on the booking grid or not: a change of "times start every" doesn't unbook a request
        $open = $this->slots($visit->appointmentType, $startsAt, $startsAt->addDay(), Actor::Staff, collect([$visit->provider]), $visit->location, $visit, exactlyAt: $startsAt)
            ->contains(fn (array $slot) => $slot['starts_at']->equalTo($startsAt));

        return match (true) {
            $open => null,
            ! $visit->provider->is_active => "{$visit->provider->first_name} {$visit->provider->last_name} no longer sees patients here",
            ProviderAbsence::where('provider_id', $visit->provider_id)->where('starts_at', '<', $visit->ends_at)->where('ends_at', '>', $visit->starts_at)->exists() => "{$visit->provider->first_name} {$visit->provider->last_name} is off then",
            LocationClosure::where(fn ($q) => $q->whereNull('location_id')->orWhere('location_id', $visit->location_id))
                ->where('starts_on', '<=', $startsAt->setTimezone($visit->location->timezone)->toDateString())
                ->where('ends_on', '>=', $startsAt->setTimezone($visit->location->timezone)->toDateString())->exists() => 'The office is closed that day',
            default => "That time isn't open any more (the schedule changed, or it's taken)",
        };
    }

    /** @return Collection<int, Collection<int, array{0: CarbonImmutable, 1: CarbonImmutable, 2: int}>> per provider: blocked range and seat of each visit */
    private function busyTimes(Collection $providerIds, CarbonImmutable $from, CarbonImmutable $to, ?Appointment $ignoring = null): Collection
    {
        // Buffers are at most a few hours; a day either side catches every visit that can reach the range.
        return Appointment::whereIn('provider_id', $providerIds)
            ->when($ignoring, fn ($q) => $q->whereKeyNot($ignoring->id))   // a visit being checked doesn't block itself
            ->whereIn('status', AppointmentStatus::blocking())
            ->where('is_overbooked', false)
            ->where('starts_at', '<', $to->addDay())
            ->where('ends_at', '>', $from->subDay())
            ->get(['provider_id', 'starts_at', 'ends_at', 'buffer_before_minutes', 'buffer_after_minutes', 'concurrency_slot'])
            ->groupBy('provider_id')
            ->map(fn (Collection $visits) => $visits->map(fn (Appointment $visit) => [
                CarbonImmutable::instance($visit->starts_at)->subMinutes($visit->buffer_before_minutes),
                CarbonImmutable::instance($visit->ends_at)->addMinutes($visit->buffer_after_minutes),
                $visit->concurrency_slot,
            ]));
    }

    /** @return list<CarbonImmutable> local midnights of every date the range touches, in the location's zone */
    private function localDays(CarbonImmutable $from, CarbonImmutable $to, string $timezone): array
    {
        $days = [];
        for ($day = $from->setTimezone($timezone)->startOfDay(); $day < $to->setTimezone($timezone); $day = $day->addDay()) {
            $days[] = $day;
        }

        return $days;
    }

    /**
     * Blocks in force at a location on a local date: the provider's date overrides when one covers the
     * date, otherwise the regular templates whose week it is.
     *
     * @param  Collection<int, ScheduleTemplate>  $templates
     * @return Collection<int, ScheduleTemplateBlock>
     */
    private function blocksOn(Collection $templates, Location $site, CarbonImmutable $day): Collection
    {
        $inForce = $templates->filter(fn (ScheduleTemplate $template) => $template->location_id === $site->id
            && $template->starts_on->toDateString() <= $day->toDateString()
            && ($template->ends_on === null || $template->ends_on->toDateString() >= $day->toDateString()));

        $overrides = $inForce->where('is_date_override', true);
        $chosen = $overrides->isNotEmpty() ? $overrides : $inForce->filter(fn (ScheduleTemplate $template) => $this->isItsWeek($template, $day));

        return $chosen->flatMap(fn (ScheduleTemplate $template) => $template->blocks->where('day_of_week', $day->dayOfWeek));
    }

    /** A template repeating every n weeks is in force on weeks 0, n, 2n… counted from its first week (weeks start on Sunday). */
    private function isItsWeek(ScheduleTemplate $template, CarbonImmutable $day): bool
    {
        if ($template->repeat_every_weeks <= 1) {
            return true;
        }

        // Counted on plain dates (UTC), so a daylight-saving week of 167 hours is still a week.
        $firstSunday = CarbonImmutable::parse($template->starts_on->toDateString(), 'UTC')->startOfWeek(CarbonInterface::SUNDAY);
        $thisSunday = CarbonImmutable::parse($day->toDateString(), 'UTC')->startOfWeek(CarbonInterface::SUNDAY);
        $weeks = intdiv((int) $firstSunday->diffInDays($thisSunday), 7);

        return $weeks % $template->repeat_every_weeks === 0;
    }

    private function blockAccepts(ScheduleTemplateBlock $block, AppointmentType $type, Actor $bookedBy, CarbonImmutable $day, CarbonImmutable $now): bool
    {
        $allowsBooker = match ($bookedBy) {
            Actor::Agent => $block->can_agent_book && $type->can_agent_book,
            Actor::PatientLink => $block->can_patient_book && $type->can_patient_book,
            default => true,
        };
        if (! $allowsBooker) {
            return false;
        }

        return match ($block->block_type) {
            BlockType::Open => true,
            BlockType::Reserved => (bool) $block->appointment_categories?->contains($type->category),
            BlockType::SameDayHold => ($type->category === AppointmentCategory::SameDay && $day->isSameDay($now->setTimezone($day->timezone)))
                || ($block->release_minutes_before !== null && $now >= $day->setTimeFromTimeString($block->start_time)->subMinutes($block->release_minutes_before)),
            BlockType::NonBookable => false,
        };
    }

    /** Minutes the visit takes with this provider: their own length for the type, else the type's. */
    private function duration(AppointmentType $type, Provider $provider): int
    {
        return $provider->pivot?->duration_minutes ?? $type->default_duration_minutes;
    }

    private function isAway(?Collection $absences, CarbonImmutable $start, CarbonImmutable $end): bool
    {
        return (bool) $absences?->contains(fn (ProviderAbsence $absence) => $absence->starts_at < $end && $absence->ends_at > $start);
    }

    /**
     * The first seat (1…max_concurrent) no visit holds over the whole range, or null when all are taken.
     *
     * @param  Collection<int, array{0: CarbonImmutable, 1: CarbonImmutable, 2: int}>  $busy
     */
    private function freeSeat(Collection $busy, CarbonImmutable $start, CarbonImmutable $end, int $seats): ?int
    {
        $taken = $busy->filter(fn (array $visit) => $visit[0] < $end && $visit[1] > $start)->pluck(2);

        for ($seat = 1; $seat <= $seats; $seat++) {
            if (! $taken->contains($seat)) {
                return $seat;
            }
        }

        return null;
    }
}
