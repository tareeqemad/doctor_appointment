<?php

namespace App\Services;

use App\Models\Location;
use App\Models\LocationClosure;
use App\Models\LocationHour;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Working time at a location: its office hours (LocationHour), in its time zone, skipping its
 * closures (a holiday for every location, or this one). "8 working hours" from Friday 3 PM, with
 * 9-to-5 weekdays, is Monday 3 PM, or Tuesday's when Monday is a holiday.
 *
 * A location with no office hours at all counts plain hours (nothing else would ever end).
 */
class BusinessClock
{
    /** How far ahead it looks for working time before falling back to plain hours. */
    private const HORIZON_DAYS = 120;

    /**
     * When something a person should answer "within `$hours`" is due, from now: in working time at
     * `$location`, or at the clinic's first location when it isn't tied to one. A text sent at 11 PM
     * is due late next morning, not at 3 AM. A clinic with no location counts plain hours.
     */
    public function dueWithin(int $hours, ?Location $location = null): CarbonImmutable
    {
        $location ??= Location::query()->where('is_active', true)->orderBy('id')->first();

        return $location ? $this->addWorkingHours(now(), $hours, $location) : CarbonImmutable::now()->addHours($hours);
    }

    /** The moment `$hours` of working time after `$from` have passed, in UTC. */
    public function addWorkingHours(CarbonInterface $from, int $hours, Location $location): CarbonImmutable
    {
        $start = CarbonImmutable::instance($from)->setTimezone($location->timezone);
        $week = $location->hours()->get()->keyBy('day_of_week');
        $plainHours = CarbonImmutable::instance($from)->addHours($hours)->utc();
        if ($week->isEmpty()) {
            return $plainHours;
        }

        $closures = $this->closures($location, $start, $start->addDays(self::HORIZON_DAYS));
        $minutesLeft = $hours * 60;
        $cursor = $start;

        for ($day = 0; $day < self::HORIZON_DAYS; $day++, $cursor = $cursor->addDay()->startOfDay()) {
            [$opens, $closes] = $this->openSpan($cursor, $week, $closures) ?? [null, null];
            $begin = $opens?->max($cursor);
            if ($begin === null || $begin->gte($closes)) {
                continue;
            }

            $minutesToday = (int) $begin->diffInMinutes($closes);
            if ($minutesToday >= $minutesLeft) {
                return $begin->addMinutes($minutesLeft)->utc();
            }
            $minutesLeft -= $minutesToday;
        }

        return $plainHours;
    }

    /** Whether the location's front desk is open at `$at`. */
    public function isOpen(CarbonInterface $at, Location $location): bool
    {
        $local = CarbonImmutable::instance($at)->setTimezone($location->timezone);
        [$opens, $closes] = $this->openSpan($local, $location->hours()->get()->keyBy('day_of_week'), $this->closures($location, $local, $local)) ?? [null, null];

        return $opens !== null && $local->gte($opens) && $local->lt($closes);
    }

    /**
     * @param  Collection<int, LocationHour>  $week
     * @param  Collection<int, LocationClosure>  $closures
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null the day's opening hours, null when closed
     */
    private function openSpan(CarbonImmutable $day, Collection $week, Collection $closures): ?array
    {
        $hours = $week->get($day->dayOfWeek);
        $closed = $closures->contains(fn (LocationClosure $closure) => $closure->starts_on->toDateString() <= $day->toDateString() && $closure->ends_on->toDateString() >= $day->toDateString());

        return $hours && ! $closed ? [$day->setTimeFromTimeString($hours->opens_at), $day->setTimeFromTimeString($hours->closes_at)] : null;
    }

    /** @return Collection<int, LocationClosure> the closures of this location (or every location) between the two days */
    private function closures(Location $location, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return LocationClosure::query()
            ->where(fn ($q) => $q->whereNull('location_id')->orWhere('location_id', $location->id))
            ->where('ends_on', '>=', $from->toDateString())
            ->where('starts_on', '<=', $to->toDateString())
            ->get();
    }
}
