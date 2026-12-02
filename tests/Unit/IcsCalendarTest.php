<?php

namespace Tests\Unit;

use App\Support\Imports\IcsCalendar;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

/** Reading an old system's calendar: every session from now on, each where it really is, none lost without a word. */
class IcsCalendarTest extends TestCase
{
    private const NOW = '2027-03-01 15:00';   // Monday, 8 AM in Utah

    /** @return list<array<string, mixed>> */
    private function read(string $events): array
    {
        $now = CarbonImmutable::parse(self::NOW, 'UTC');

        return IcsCalendar::sessions("BEGIN:VCALENDAR\r\nVERSION:2.0\r\n{$events}END:VCALENDAR\r\n", 'America/Denver', $now, $now->addMonths(12));
    }

    private function event(string $uid, string $start, string $more = '', string $summary = 'Sam Lee'): string
    {
        return "BEGIN:VEVENT\r\nUID:{$uid}\r\nDTSTART{$start}\r\nDURATION:PT1H\r\nSUMMARY:{$summary}\r\n{$more}END:VEVENT\r\n";
    }

    /** @return list<string> each session's local start */
    private function starts(array $sessions): array
    {
        return array_map(fn (array $session) => $session['starts_at']?->setTimezone('America/Denver')->format('D M j H:i'), $sessions);
    }

    public function test_a_series_that_began_years_ago_gives_every_session_from_now_on(): void
    {
        $sessions = $this->read($this->event('w', ';TZID=America/Denver:20190107T090000', "RRULE:FREQ=WEEKLY\r\n"));

        $this->assertSame('Mon Mar 1 09:00', $this->starts($sessions)[0]);
        $this->assertCount(53, $sessions);   // a year of Mondays, the past ones left behind
        $this->assertNull($sessions[0]['problem']);
        $this->assertCount(366, $this->read($this->event('d', ';TZID=America/Denver:20260101T090000', "RRULE:FREQ=DAILY\r\n")));
    }

    public function test_a_series_counted_from_its_start_still_ends_on_its_count(): void
    {
        // 70 Mondays from Jan 5, 2026: the first 60 are past, the last 10 start today
        $sessions = $this->read($this->event('c', ';TZID=America/Denver:20260105T090000', "RRULE:FREQ=WEEKLY;COUNT=70\r\n"));

        $this->assertCount(10, $sessions);
        $this->assertSame(['Mon Mar 1 09:00', 'Mon May 3 09:00'], [$this->starts($sessions)[0], $this->starts($sessions)[9]]);
    }

    public function test_a_series_until_a_date_includes_that_day(): void
    {
        $this->assertSame(['Mon Mar 1 09:00', 'Mon Mar 8 09:00', 'Mon Mar 15 09:00'],
            $this->starts($this->read($this->event('u', ';TZID=America/Denver:20270301T090000', "RRULE:FREQ=WEEKLY;UNTIL=20270315\r\n"))));
    }

    public function test_weeks_start_on_the_day_the_series_says(): void
    {
        // every other week on Tuesday and Sunday, weeks starting Sunday (RFC 5545's own example)
        $sessions = $this->read($this->event('k', ';TZID=America/Denver:20270302T090000', "RRULE:FREQ=WEEKLY;INTERVAL=2;COUNT=4;BYDAY=TU,SU;WKST=SU\r\n"));

        $this->assertSame(['Tue Mar 2 09:00', 'Sun Mar 14 09:00', 'Tue Mar 16 09:00', 'Sun Mar 28 09:00'], $this->starts($sessions));
    }

    public function test_extra_dates_are_sessions_too(): void
    {
        $sessions = $this->read($this->event('x', ';TZID=America/Denver:20270301T090000', "RRULE:FREQ=WEEKLY;COUNT=2\r\nRDATE;TZID=America/Denver:20270304T130000\r\n"));

        $this->assertSame(['Mon Mar 1 09:00', 'Mon Mar 8 09:00', 'Thu Mar 4 13:00'], $this->starts($sessions));
    }

    public function test_a_second_entry_with_the_same_uid_is_kept_for_a_person(): void
    {
        $sessions = $this->read($this->event('same', ':20270310T160000Z').$this->event('same', ':20270310T160000Z', summary: 'Ann Lee'));

        $this->assertCount(2, $sessions);
        $this->assertNull($sessions[0]['problem']);
        $this->assertSame('Another entry of the old calendar has the same ID (UID): book it by hand', $sessions[1]['problem']);
        $this->assertNotSame($sessions[0]['key'], $sessions[1]['key']);
    }

    public function test_a_windows_zone_name_is_read_whole_never_by_a_part_of_it(): void
    {
        [$mountain, $canada, $display] = $this->read(
            $this->event('a', ';TZID=Mountain Standard Time:20270310T090000')
            .$this->event('b', ';TZID=Canada Central Standard Time:20270310T090000')
            .$this->event('c', ';TZID="(UTC-05:00) Eastern Time (US & Canada)":20270310T090000'),
        );

        $this->assertSame('Wed Mar 10 09:00', $this->starts([$mountain])[0]);
        $this->assertNull($canada['starts_at']);
        $this->assertStringContainsString("isn't one this import knows", $canada['problem']);
        $this->assertSame('2027-03-10 14:00', $display['starts_at']->format('Y-m-d H:i'));
    }
}
