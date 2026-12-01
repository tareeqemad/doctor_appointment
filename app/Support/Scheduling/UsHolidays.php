<?php

namespace App\Support\Scheduling;

use Carbon\CarbonImmutable;

/**
 * The days a US clinic often closes, offered on the Time off page for the clinic to pick: each clinic
 * keeps its own closures (a therapist may work July 4th; a pediatric clinic may close the day after
 * Thanksgiving). Federal holidays that fall on a weekend are given on the weekday they're observed.
 */
final class UsHolidays
{
    /** @return list<array{key: string, name: string, date: string, federal: bool}> the year's days, in date order */
    public static function for(int $year): array
    {
        $nth = fn (int $month, int $weekday, int $n) => CarbonImmutable::create($year, $month)->nthOfMonth($n, $weekday);
        $last = fn (int $month, int $weekday) => CarbonImmutable::create($year, $month)->lastOfMonth($weekday);
        $fixed = fn (int $month, int $day) => self::observed(CarbonImmutable::create($year, $month, $day));
        $thanksgiving = $nth(11, CarbonImmutable::THURSDAY, 4);

        $days = [
            ['new_year', "New Year's Day", $fixed(1, 1), true],
            ['mlk', 'Martin Luther King Jr. Day', $nth(1, CarbonImmutable::MONDAY, 3), true],
            ['presidents', "Presidents' Day", $nth(2, CarbonImmutable::MONDAY, 3), true],
            ['memorial', 'Memorial Day', $last(5, CarbonImmutable::MONDAY), true],
            ['juneteenth', 'Juneteenth', $fixed(6, 19), true],
            ['independence', 'Independence Day', $fixed(7, 4), true],
            ['labor', 'Labor Day', $nth(9, CarbonImmutable::MONDAY, 1), true],
            ['columbus', "Columbus / Indigenous Peoples' Day", $nth(10, CarbonImmutable::MONDAY, 2), true],
            ['veterans', 'Veterans Day', $fixed(11, 11), true],
            ['thanksgiving', 'Thanksgiving', $thanksgiving, true],
            ['after_thanksgiving', 'Day after Thanksgiving', $thanksgiving->addDay(), false],
            ['christmas_eve', 'Christmas Eve', CarbonImmutable::create($year, 12, 24), false],
            ['christmas', 'Christmas Day', $fixed(12, 25), true],
            ['new_years_eve', "New Year's Eve", CarbonImmutable::create($year, 12, 31), false],
        ];

        return collect($days)
            ->map(fn (array $day) => ['key' => $day[0], 'name' => $day[1], 'date' => $day[2]->toDateString(), 'federal' => $day[3]])
            ->sortByDesc('federal')->unique('date')   // an observed holiday on the same day as another (Christmas on Friday the 24th) is listed once
            ->sortBy('date')->values()->all();
    }

    /** A holiday on a Saturday is observed the Friday before; on a Sunday, the Monday after. */
    private static function observed(CarbonImmutable $day): CarbonImmutable
    {
        return match ($day->dayOfWeek) {
            CarbonImmutable::SATURDAY => $day->subDay(),
            CarbonImmutable::SUNDAY => $day->addDay(),
            default => $day,
        };
    }
}
