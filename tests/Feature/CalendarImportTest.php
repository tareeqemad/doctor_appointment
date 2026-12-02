<?php

namespace Tests\Feature;

use App\Enums\IdentifierType;
use App\Enums\ImportStatus;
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
        AppointmentType::factory()->for($this->clinic)->create(['code' => 'THERAPY', 'name' => 'Therapy session', 'default_duration_minutes' => 60]);
        AppointmentType::factory()->for($this->clinic)->create(['code' => 'INTENSIVE', 'name' => 'Intensive', 'default_duration_minutes' => 120]);
    }

    /** One calendar entry as a feed writes it. */
    private function event(string $uid, string $start, string $end, string $summary, string $extra = ''): string
    {
        return "BEGIN:VEVENT\r\nUID:{$uid}\r\nDTSTART{$start}\r\n".($end ? "DTEND{$end}\r\n" : '')."SUMMARY:{$summary}\r\n{$extra}END:VEVENT\r\n";
    }

    private function upload(string $events, array $overrides = []): DataImport
    {
        $ics = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Old system//EN\r\n{$events}END:VCALENDAR\r\n";
        $this->post('/settings/import/calendar', [
            'file' => UploadedFile::fake()->createWithContent('calendar.ics', $ics), 'provider' => $this->danielle->ulid, 'location' => $this->online->ulid,
            'type' => 'THERAPY', 'visit_mode' => 'telehealth', ...$overrides,
        ])->assertSessionHasNoErrors()->assertRedirect();

        return DataImport::latest('id')->firstOrFail();
    }

    public function test_the_sessions_ahead_are_found_by_id_or_name_shown_then_booked_on_the_same_day_and_time(): void
    {
        $jordan = Patient::factory()->for($this->clinic)->create(['first_name' => 'Jordan', 'last_name' => 'Reyes', 'status' => 'active']);
        PatientIdentifier::create(['organization_id' => $this->clinic->id, 'patient_id' => $jordan->id, 'identifier_type' => IdentifierType::ExternalSystemId, 'source_system' => 'SessionsHealth', 'value' => 'SH00011']);
        Patient::factory()->for($this->clinic)->create(['first_name' => 'Sam', 'last_name' => 'Lee', 'status' => 'active']);
        Appointment::factory()->for($this->clinic)->create(['provider_id' => $this->danielle->id, 'location_id' => $this->online->id, 'starts_at' => CarbonImmutable::parse('2027-03-04 16:00', 'UTC'), 'ends_at' => CarbonImmutable::parse('2027-03-04 17:00', 'UTC')]);

        $import = $this->upload(implode('', [
            $this->event('a1', ';TZID=America/Denver:20270302T090000', ';TZID=America/Denver:20270302T100000', 'SH00011'),
            $this->event('a2', ':20270303T220000Z', '', "Sam Lee \u{2013} Intensive", "DURATION:PT2H\r\nDESCRIPTION:Bring the work\\, from last time\r\n"),
            $this->event('a3', ';TZID=America/Denver:20270305T090000', ';TZID=America/Denver:20270305T100000', 'SH00011', "STATUS:CANCELLED\r\n"),
            $this->event('a4', ':20270201T160000Z', ':20270201T170000Z', 'SH00011'),   // already happened: not even read
            $this->event('a5', ':20270308T160000Z', ':20270308T170000Z', 'Riley Nobody'),
            $this->event('a6', ':20270309T160000Z', ':20270309T170000Z', 'Jordan Reyes & Sam Lee'),
            $this->event('a7', ':20270304T163000Z', ':20270304T173000Z', "Sam\r\n  Lee"),   // a folded line; and the time is taken
        ]));

        $this->get("/settings/import/calendar/{$import->id}")->assertInertia(fn (Assert $page) => $page
            ->component('settings/ImportCalendar')
            ->where('upload.counts', ['failed' => 3, 'pending' => 2, 'skipped' => 1])
            ->where('sessions.0.when', 'Tue, Mar 2, 2027 9:00 AM')->where('sessions.0.client', 'Jordan Reyes')->where('sessions.0.type', 'Therapy session')
            ->where('sessions.1.client', 'Sam Lee')->where('sessions.1.type', 'Intensive')->where('sessions.1.minutes', 120)   // the entry names its type
            ->where('sessions.2.why', 'Something else is booked then')->where('sessions.2.client', 'Sam Lee')   // who it was with, to book at another time
            ->where('sessions.3.why', 'Cancelled in the old calendar')
            ->where('sessions.4.why', 'No patient by this name or ID')
            ->where('sessions.5.why', 'More than one patient in it: a session together is booked from their page'));

        $this->post("/settings/import/calendar/{$import->id}/run")->assertSessionHas('success', '2 visits booked on the calendar.');
        $this->assertSame(ImportStatus::Done, $import->fresh()->status);
        $booked = Appointment::where('patient_id', $jordan->id)->sole();
        $this->assertTrue($booked->starts_at->equalTo(CarbonImmutable::parse('2027-03-02 09:00', 'America/Denver')));
        $this->assertSame([$this->danielle->id, 'telehealth', 'confirmed'], [$booked->provider_id, $booked->visit_mode->value, $booked->status->value]);
        $this->assertSame(0, $booked->reminders()->count());   // reminders only when asked (the old system may still send its own)

        // the same calendar again: nothing twice
        $again = $this->upload($this->event('a1', ';TZID=America/Denver:20270302T090000', ';TZID=America/Denver:20270302T100000', 'SH00011'), ['remind' => true]);
        $this->get("/settings/import/calendar/{$again->id}")->assertInertia(fn (Assert $page) => $page->where('sessions.0.why', 'Already imported'));
    }

    public function test_vistora_reminds_them_when_asked(): void
    {
        Patient::factory()->for($this->clinic)->create(['first_name' => 'Sam', 'last_name' => 'Lee', 'status' => 'active']);
        $import = $this->upload($this->event('b1', ':20270310T160000Z', ':20270310T170000Z', 'Sam Lee'), ['remind' => true]);
        $this->post("/settings/import/calendar/{$import->id}/run");

        $this->assertSame(1, Appointment::sole()->reminders()->count());
    }

    public function test_a_link_must_be_a_public_https_calendar(): void
    {
        $base = ['provider' => $this->danielle->ulid, 'location' => $this->online->ulid, 'type' => 'THERAPY', 'visit_mode' => 'telehealth'];
        $this->post('/settings/import/calendar', ['link' => 'http://example.com/feed.ics', ...$base])->assertSessionHasErrors('link');
        $this->post('/settings/import/calendar', ['link' => 'https://localhost/feed.ics', ...$base])->assertSessionHasErrors('link');   // never the server's own network
        $this->post('/settings/import/calendar', ['link' => 'https://127.0.0.1/feed.ics', ...$base])->assertSessionHasErrors('link');
        $this->assertSame(0, DataImport::count());
    }
}
