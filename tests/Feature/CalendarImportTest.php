<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\IdentifierType;
use App\Enums\ImportStatus;
use App\Jobs\RunImportCheck;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\DataImport;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientIdentifier;
use App\Models\Provider;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Settings → Import → the sessions ahead, from the old system's calendar feed (.ics). */
class CalendarImportTest extends TestCase
{
    use RefreshDatabase;

    private Organization $clinic;

    private Provider $danielle;

    private Location $online;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2027-03-01 15:00', 'UTC'));   // Monday, 8 AM in Utah
        $this->clinic = Organization::factory()->create(['timezone' => 'America/Denver']);
        $this->signInToClinic($this->clinic);
        $this->online = Location::factory()->for($this->clinic)->create(['name' => 'Online', 'timezone' => 'America/Denver']);
        $this->danielle = Provider::factory()->for($this->clinic)->create(['first_name' => 'Danielle', 'last_name' => 'Szasz']);
        foreach ([['THERAPY', 'Therapy session', 60], ['INTENSIVE', 'Intensive', 120]] as [$code, $name, $minutes]) {
            AppointmentType::factory()->for($this->clinic)->create(['code' => $code, 'name' => $name, 'default_duration_minutes' => $minutes, 'buffer_after_minutes' => 10, 'allowed_visit_mode' => 'either'])
                ->providers()->attach($this->danielle->id, ['organization_id' => $this->clinic->id]);
        }
    }

    private function client(string $first, string $last, array $more = []): Patient
    {
        return Patient::factory()->for($this->clinic)->create(['first_name' => $first, 'last_name' => $last, 'status' => 'active', ...$more]);
    }

    private function oldId(Patient $client, string $id, string $system = 'SessionsHealth'): void
    {
        PatientIdentifier::create(['organization_id' => $this->clinic->id, 'patient_id' => $client->id, 'identifier_type' => IdentifierType::ExternalSystemId, 'source_system' => $system, 'value' => $id]);
    }

    /** One calendar entry as a feed writes it. */
    private function event(string $uid, string $start, string $end, string $summary, string $extra = ''): string
    {
        return "BEGIN:VEVENT\r\nUID:{$uid}\r\nDTSTART{$start}\r\n".($end ? "DTEND{$end}\r\n" : '')."SUMMARY:{$summary}\r\n{$extra}END:VEVENT\r\n";
    }

    private function calendar(string $events): string
    {
        return "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Old system//EN\r\n{$events}END:VCALENDAR\r\n";
    }

    private function settings(array $overrides = []): array
    {
        return ['provider' => $this->danielle->ulid, 'location' => $this->online->ulid, 'type' => 'THERAPY', 'visit_mode' => 'telehealth', 'source_system' => 'SessionsHealth', ...$overrides];
    }

    private function upload(string $events, array $overrides = []): DataImport
    {
        $this->post('/settings/import/calendar', ['file' => UploadedFile::fake()->createWithContent('calendar.ics', $this->calendar($events)), ...$this->settings($overrides)])
            ->assertSessionHasNoErrors()->assertRedirect();

        return DataImport::latest('id')->firstOrFail();
    }

    private function page(DataImport $import): Assert
    {
        $page = null;
        $this->get("/settings/import/calendar/{$import->id}?show=all")->assertInertia(function (Assert $inertia) use (&$page) {
            $page = $inertia;
        });

        return $page;
    }

    public function test_the_sessions_ahead_are_found_by_their_id_or_whole_name_shown_then_booked_as_they_were(): void
    {
        $jordan = $this->client('Jordan', 'Reyes');
        $this->oldId($jordan, 'SH00011');
        $this->client('Sam', 'Lee');
        Appointment::factory()->for($this->clinic)->create(['provider_id' => $this->danielle->id, 'location_id' => $this->online->id, 'starts_at' => CarbonImmutable::parse('2027-03-04 16:00', 'UTC'), 'ends_at' => CarbonImmutable::parse('2027-03-04 17:00', 'UTC')]);

        $import = $this->upload(implode('', [
            $this->event('a1', ';TZID=America/Denver:20270302T090000', ';TZID=America/Denver:20270302T100000', 'SH00011'),
            $this->event('a2', ':20270303T220000Z', '', 'Sam Lee - Intensive', "DURATION:PT2H\r\nDESCRIPTION:Zoom meeting ID 845 1234 SH00011\r\n"),   // what the description says never picks the client
            $this->event('a3', ';TZID=America/Denver:20270305T090000', ';TZID=America/Denver:20270305T100000', 'SH00011', "STATUS:CANCELLED\r\n"),
            $this->event('a4', ':20270201T160000Z', ':20270201T170000Z', 'SH00011'),   // already happened: left out, counted
            $this->event('a5', ':20270308T160000Z', ':20270308T170000Z', 'Riley Nobody'),
            $this->event('a6', ':20270309T160000Z', ':20270309T170000Z', 'Jordan & Sam'),
            $this->event('a7', ':20270304T163000Z', ':20270304T173000Z', "Sam\r\n  Lee"),   // a folded line; and the time is taken
        ]));

        $this->get("/settings/import/calendar/{$import->id}?show=all")->assertInertia(fn (Assert $page) => $page
            ->component('settings/ImportCalendar')
            ->where('upload.counts', ['failed' => 3, 'pending' => 2, 'skipped' => 1])
            ->where('sessions.data.0.when', 'Tue, Mar 2, 2027 9:00 AM')->where('sessions.data.0.client', 'Jordan Reyes')->where('sessions.data.0.by', 'id')->where('sessions.data.0.type', 'Therapy session')
            ->where('sessions.data.1.client', 'Sam Lee')->where('sessions.data.1.by', 'name')->where('sessions.data.1.type', 'Intensive')->where('sessions.data.1.minutes', 120)
            ->where('sessions.data.2.client', 'Sam Lee')->where('sessions.data.2.why', 'Something else is booked then')
            ->where('sessions.data.3.why', 'Cancelled in the old calendar')
            ->where('sessions.data.4.why', 'No patient by this name or ID (import them, then check again)')
            ->where('sessions.data.5.why', 'Two patients in one entry: a session together is booked from their couple\'s or family\'s page'));

        $this->post("/settings/import/calendar/{$import->id}/run")->assertSessionHas('success');
        $this->assertSame(ImportStatus::Done, $import->fresh()->status);
        $booked = Appointment::where('patient_id', $jordan->id)->sole();
        $this->assertTrue($booked->starts_at->equalTo(CarbonImmutable::parse('2027-03-02 09:00', 'America/Denver')));
        $this->assertSame([$this->danielle->id, 'telehealth', 'confirmed', 10], [$booked->provider_id, $booked->visit_mode->value, $booked->status->value, $booked->buffer_after_minutes]);
        $this->assertSame(0, $booked->reminders()->count());   // reminders only when asked (the old system may still send its own)
    }

    public function test_a_client_is_never_guessed(): void
    {
        $ann = $this->client('Ann', 'Lee');
        $this->oldId($this->client('Old', 'Client', ['status' => 'inactive']), '204');
        $this->oldId($this->client('Pat', 'Other'), 'SH00077', 'TherapyNotes');   // another system's ID
        $this->oldId($ann, 'SH00012');
        $this->client('Chris', 'Taylor');
        $this->client('Chris', 'Taylor');
        $this->client('Gone', 'Away', ['status' => 'inactive']);

        $import = $this->upload(implode('', [
            $this->event('b1', ':20270310T160000Z', ':20270310T170000Z', 'Ann Lee', "DESCRIPTION:Room 204\r\n"),
            $this->event('b2', ':20270311T160000Z', ':20270311T170000Z', 'Mary Ann Lee'),   // a whole name, not a part of one
            $this->event('b3', ':20270312T160000Z', ':20270312T170000Z', 'SH00077'),
            $this->event('b4', ':20270315T160000Z', ':20270315T170000Z', 'SH00012 Chris Taylor'),
            $this->event('b5', ':20270316T160000Z', ':20270316T170000Z', 'Chris Taylor'),
            $this->event('b6', ':20270317T160000Z', ':20270317T170000Z', 'Gone Away'),
            $this->event('b7', ':20270318T160000Z', ':20270318T170000Z', 'lee, ann - therapy session'),
        ]));

        $this->page($import)
            ->where('sessions.data.0.client', 'Ann Lee')
            ->where('sessions.data.1.why', 'No patient by this name or ID (import them, then check again)')
            ->where('sessions.data.2.why', 'No patient by this name or ID (import them, then check again)')
            ->where('sessions.data.3.why', 'Its ID is another patient\'s than its name: check it by hand')
            ->where('sessions.data.4.why', '2 patients have this name: book it from the right chart')
            ->where('sessions.data.5.why', 'Their care has ended here: resume it on their chart to book')
            ->where('sessions.data.6.client', 'Ann Lee')->where('sessions.data.6.status.value', 'pending');
    }

    public function test_importing_the_calendar_again_follows_what_moved_or_was_cancelled_there(): void
    {
        $this->client('Sam', 'Lee');
        $first = $this->upload($this->event('c1', ':20270310T160000Z', ':20270310T170000Z', 'Sam Lee').$this->event('c2', ':20270311T160000Z', ':20270311T170000Z', 'Sam Lee'), ['remind' => true]);
        $this->post("/settings/import/calendar/{$first->id}/run");
        $this->assertSame(2, Appointment::count());

        $again = $this->upload($this->event('c1', ':20270312T180000Z', ':20270312T190000Z', 'Sam Lee').$this->event('c2', ':20270311T160000Z', ':20270311T170000Z', 'Sam Lee', "STATUS:CANCELLED\r\n"));
        $this->page($again)
            ->where('sessions.data.0.note', 'Cancelled in the old calendar: cancels it here')
            ->where('sessions.data.1.note', 'Moved in the old calendar: from Wed, Mar 10 9:00 AM');
        $this->post("/settings/import/calendar/{$again->id}/run");

        $moved = Appointment::where('idempotency_key', 'like', 'calendar:%')->orderBy('starts_at')->get();
        $this->assertSame(2, $moved->count());   // nothing twice
        $this->assertSame(AppointmentStatus::Cancelled, $moved->firstWhere('status', AppointmentStatus::Cancelled)?->status);
        $this->assertTrue($moved->firstWhere('status', AppointmentStatus::Confirmed)->starts_at->equalTo(CarbonImmutable::parse('2027-03-12 18:00', 'UTC')));
        $this->assertSame(['ahead', 'join'], $moved->firstWhere('status', AppointmentStatus::Confirmed)->reminders()->orderBy('scheduled_at')->get()->map(fn ($r) => $r->kind->value)->all());   // its reminders followed it (a video session: one to join too)

        $third = $this->upload($this->event('c1', ':20270312T180000Z', ':20270312T190000Z', 'Sam Lee'));
        $this->page($third)->where('sessions.data.0.why', 'Already booked');
    }

    public function test_a_weekly_client_comes_over_week_by_week_and_a_missing_one_after_a_check_again(): void
    {
        $import = $this->upload(implode('', [
            $this->event('w1', ';TZID=America/Denver:20270104T090000', ';TZID=America/Denver:20270104T100000', 'Sam Lee', "RRULE:FREQ=WEEKLY;COUNT=12\r\nEXDATE;TZID=America/Denver:20270308T090000\r\n"),
            $this->event('w1', ';TZID=America/Denver:20270316T110000', ';TZID=America/Denver:20270316T120000', 'Sam Lee', "RECURRENCE-ID;TZID=America/Denver:20270315T090000\r\n"),
        ]));
        // weeks 9–12 of 12 are ahead (Mar 8 taken out, Mar 15 moved to Tuesday 11:00); none can be booked before Sam is a client here
        $this->page($import)->where('upload.counts', ['failed' => 3])
            ->where('sessions.data.0.when', 'Mon, Mar 1, 2027 9:00 AM')->where('sessions.data.1.when', 'Tue, Mar 16, 2027 11:00 AM')->where('sessions.data.2.when', 'Mon, Mar 22, 2027 9:00 AM');

        $this->client('Sam', 'Lee');
        $this->post("/settings/import/calendar/{$import->id}/check")->assertSessionHas('success');
        $this->post("/settings/import/calendar/{$import->id}/run");
        $this->assertSame(3, Appointment::count());
        $this->assertTrue(Appointment::orderBy('starts_at')->skip(1)->first()->starts_at->equalTo(CarbonImmutable::parse('2027-03-16 11:00', 'America/Denver')));
    }

    public function test_telehealth_across_state_lines_needs_a_license_there(): void
    {
        $this->danielle->licenses()->create(['organization_id' => $this->clinic->id, 'state' => 'UT', 'license_number' => 'X1']);
        $this->client('Cal', 'Ifornia')->addresses()->create(['organization_id' => $this->clinic->id, 'address_type' => 'home', 'state' => 'CA', 'is_primary' => true]);

        $import = $this->upload($this->event('d1', ':20270310T160000Z', ':20270310T170000Z', 'Cal Ifornia'));
        $this->page($import)->where('sessions.data.0.why', fn (string $why) => str_contains($why, "isn't licensed in CA"));
    }

    public function test_reminders_are_said_to_reach_only_those_who_take_texts(): void
    {
        $this->client('Sam', 'Lee')->phones()->update(['can_receive_sms' => false]);
        $import = $this->upload($this->event('e1', ':20270310T160000Z', ':20270310T170000Z', 'Sam Lee'), ['remind' => true]);

        $this->page($import)->where('upload.summary.cannot_text', 1)->where('upload.summary.clients', 1);
    }

    public function test_booking_runs_once_at_a_time(): void
    {
        $this->client('Sam', 'Lee');
        $import = $this->upload($this->event('f1', ':20270310T160000Z', ':20270310T170000Z', 'Sam Lee'));
        $import->update(['status' => ImportStatus::Importing]);   // another request is booking it

        $this->post("/settings/import/calendar/{$import->id}/run")->assertStatus(409);
        $this->assertSame(0, Appointment::count());
    }

    public function test_a_link_is_fetched_only_from_the_public_internet_over_https(): void
    {
        foreach (['http://example.com/feed.ics', 'https://localhost/feed.ics', 'https://127.0.0.1/feed.ics', 'https://[::1]/feed.ics', 'https://100.100.100.200/feed.ics',
            'https://169.254.169.254/latest', 'https://10.0.0.5/feed.ics', 'https://8.8.8.8:8443/feed.ics', 'https://user:pw@8.8.8.8/feed.ics'] as $link) {
            $this->post('/settings/import/calendar', ['link' => $link, ...$this->settings()])->assertSessionHasErrors('link');
        }
        $this->assertSame(0, DataImport::count());
        $this->post('/settings/import/calendar', ['link' => 'https://8.8.8.8/feed.ics', ...$this->settings()]);
        $this->post('/settings/import/calendar', ['link' => 'https://8.8.8.8/feed.ics', ...$this->settings()])->assertStatus(429);   // ten a minute
        $this->travel(1)->minutes();

        Http::fake([
            'https://8.8.8.8/moved' => Http::response('', 302, ['Location' => 'https://10.0.0.5/feed.ics']),   // a redirect is checked like the link
            'https://8.8.8.8/feed.ics' => Http::response($this->calendar($this->event('g1', ':20270310T160000Z', ':20270310T170000Z', 'Sam Lee'))),
        ]);
        $this->post('/settings/import/calendar', ['link' => 'https://8.8.8.8/moved', ...$this->settings()])->assertSessionHasErrors('link');
        $this->post('/settings/import/calendar', ['link' => 'webcal://8.8.8.8/feed.ics', ...$this->settings()])->assertSessionHasNoErrors();
        $this->assertSame(1, DataImport::sole()->rows()->count());
    }

    public function test_a_session_gone_from_the_old_calendar_is_cancelled_here_and_a_moved_series_is_not_booked_twice(): void
    {
        $sam = $this->client('Sam', 'Lee');
        $weekly = fn (string $time) => $this->event('s1', ";TZID=America/Denver:20270308T{$time}", ';TZID=America/Denver:20270308T'.sprintf('%02d', (int) substr($time, 0, 2) + 1).'0000', 'Sam Lee', "RRULE:FREQ=WEEKLY;COUNT=4\r\n");
        $first = $this->upload($weekly('090000').$this->event('one', ':20270302T160000Z', ':20270302T170000Z', 'Sam Lee'));
        $this->post("/settings/import/calendar/{$first->id}/run");
        $this->assertSame(5, Appointment::where('status', AppointmentStatus::Confirmed)->count());

        // the whole series moved to 2 PM there ("edit all"), and the single session was deleted there
        $again = $this->upload($weekly('140000'));
        $this->page($again)->where('upload.counts', ['pending' => 9])->where('upload.summary.actions.book', 4)->where('upload.summary.actions.cancel', 5)
            ->where('sessions.data.0.note', 'No longer in the old calendar (deleted there, or its series changed): cancels it here');
        $this->post("/settings/import/calendar/{$again->id}/run");

        $confirmed = Appointment::where('patient_id', $sam->id)->where('status', AppointmentStatus::Confirmed)->orderBy('starts_at')->get();
        $this->assertSame(4, $confirmed->count());   // the 2 PM weeks, not both
        $this->assertSame('14:00', $confirmed->first()->starts_at->setTimezone('America/Denver')->format('H:i'));
        $this->assertSame(5, Appointment::where('status', AppointmentStatus::Cancelled)->count());

        // a shorter file covers less: it cancels nothing beyond its last session
        $short = $this->upload($this->event('s1', ';TZID=America/Denver:20270308T140000', ';TZID=America/Denver:20270308T150000', 'Sam Lee', "RECURRENCE-ID;TZID=America/Denver:20270308T140000\r\n"));
        $this->page($short)->where('upload.counts', ['skipped' => 1]);
    }

    public function test_only_the_newest_read_of_a_calendar_moves_or_books(): void
    {
        $this->client('Sam', 'Lee');
        $older = $this->upload($this->event('m1', ':20270310T160000Z', ':20270310T170000Z', 'Sam Lee'));
        $this->post("/settings/import/calendar/{$older->id}/run");
        $newer = $this->upload($this->event('m1', ':20270311T160000Z', ':20270311T170000Z', 'Sam Lee'));
        $this->post("/settings/import/calendar/{$newer->id}/run");

        $this->page($older)->where('upload.replaced_by', $newer->id);
        $this->post("/settings/import/calendar/{$older->id}/check")->assertStatus(409);
        $this->post("/settings/import/calendar/{$older->id}/run")->assertStatus(409);
        $this->assertTrue(Appointment::sole()->starts_at->equalTo(CarbonImmutable::parse('2027-03-11 16:00', 'UTC')));   // where the calendar has it now
    }

    public function test_an_entry_now_with_someone_else_or_named_by_a_bare_number_waits_for_a_person(): void
    {
        $sam = $this->client('Sam', 'Lee');
        $this->client('Ann', 'Lee');
        $this->oldId($sam, '120');
        $first = $this->upload($this->event('r1', ':20270310T160000Z', ':20270310T170000Z', 'Sam Lee').$this->event('r2', ':20270311T160000Z', ':20270311T180000Z', 'Intensive 120'));
        $this->page($first)->where('sessions.data.1.why', 'A number alone isn\'t sure to be a patient\'s ID: book it from their chart');
        $this->post("/settings/import/calendar/{$first->id}/run");

        $again = $this->upload($this->event('r1', ':20270310T160000Z', ':20270310T170000Z', 'Ann Lee'));
        $this->page($again)->where('sessions.data.0.why', 'Now with another patient in the old calendar: check it by hand');
        $this->assertSame($sam->id, Appointment::sole()->patient_id);
    }

    public function test_a_session_is_held_the_way_its_type_is(): void
    {
        $this->client('Sam', 'Lee');
        AppointmentType::where('code', 'INTENSIVE')->update(['allowed_visit_mode' => 'telehealth']);
        $import = $this->upload($this->event('v1', ':20270310T160000Z', ':20270310T180000Z', 'Sam Lee - Intensive').$this->event('v2', ':20270311T160000Z', ':20270311T170000Z', 'Sam Lee'), ['visit_mode' => '']);

        $this->page($import)->where('sessions.data.1.why', 'Therapy session can be in person or telehealth: import the calendar again saying which');
        $this->post("/settings/import/calendar/{$import->id}/run");
        $this->assertSame('telehealth', Appointment::sole()->visit_mode->value);
    }

    public function test_a_calendar_is_checked_in_the_background_then_shown_a_page_at_a_time(): void
    {
        config(['ui.index.per_page' => 2]);
        $this->client('Sam', 'Lee');
        Queue::fake();
        $import = $this->upload(implode('', array_map(fn (int $day) => $this->event("p{$day}", ":202703{$day}T160000Z", ":202703{$day}T170000Z", 'Sam Lee'), [10, 11, 12])));

        $this->page($import)->where('upload.checking', ['done' => 0, 'of' => 3])->where('sessions.data', [])->where('total', 0);
        $this->post("/settings/import/calendar/{$import->id}/run")->assertStatus(409);   // booking does what a finished check found
        $this->post("/settings/import/calendar/{$import->id}/check")->assertStatus(409);   // one check at a time

        app()->call([new RunImportCheck($this->clinic->id, $import->id), 'handle']);
        $this->page($import)->where('upload.checking', null)->where('upload.checked', true)->where('upload.summary.actions', ['book' => 3])
            ->where('total', 3)->has('sessions.data', 2);   // the first page; more as one scrolls
    }
}
