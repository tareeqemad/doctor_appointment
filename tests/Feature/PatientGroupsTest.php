<?php

namespace Tests\Feature;

use App\Actions\Patients\MergePatients;
use App\Actions\Settings\InstallDefaultConstants;
use App\Enums\AppointmentStatus;
use App\Enums\BlockType;
use App\Enums\TypeAudience;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientGroup;
use App\Models\ProgressNote;
use App\Models\Provider;
use App\Models\ScheduleTemplate;
use App\Services\SmsService;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Couples and families seen together: their own charts, sessions together, and notes kept apart. */
class PatientGroupsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $clinic;

    private Location $location;

    private Provider $provider;

    private Patient $alex;

    private Patient $sam;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2027-03-01 06:00', 'UTC')); // Monday, 1:00 AM in New York
        $this->clinic = Organization::factory()->create();
        (new InstallDefaultConstants)->handle($this->clinic);
        $this->signInToClinic($this->clinic);

        $this->location = Location::factory()->for($this->clinic)->create(['timezone' => 'America/New_York']);
        $this->provider = Provider::factory()->for($this->clinic)->create();
        $this->provider->locations()->attach($this->location->id, ['organization_id' => $this->clinic->id]);
        $type = AppointmentType::factory()->for($this->clinic)->forPeople(TypeAudience::Couple)->create(['code' => 'CPL', 'default_duration_minutes' => 60, 'buffer_after_minutes' => 0]);
        $type->providers()->attach($this->provider->id, ['organization_id' => $this->clinic->id]);
        $week = ScheduleTemplate::factory()->create(['organization_id' => $this->clinic->id, 'provider_id' => $this->provider->id, 'location_id' => $this->location->id, 'starts_on' => '2027-02-28']);
        foreach (range(1, 5) as $day) {
            $week->blocks()->create(['organization_id' => $this->clinic->id, 'day_of_week' => $day, 'start_time' => '08:00', 'end_time' => '12:00', 'block_type' => BlockType::Open]);
        }

        $this->alex = Patient::factory()->for($this->clinic)->create(['first_name' => 'Alex', 'last_name' => 'Rivera', 'status' => 'active']);
        $this->sam = Patient::factory()->for($this->clinic)->create(['first_name' => 'Sam', 'last_name' => 'Rivera', 'status' => 'active']);
    }

    public function test_a_couple_is_started_from_a_chart_and_booked_together_by_its_main_contact(): void
    {
        $this->post("/patients/{$this->alex->ulid}/groups", ['kind' => 'couple', 'people' => [$this->sam->ulid]])
            ->assertRedirect('/patients/together/'.PatientGroup::sole()->ulid)
            ->assertSessionHas('success', 'Alex & Sam Rivera: sessions together can be booked now.');
        $this->post("/patients/{$this->alex->ulid}/groups", ['kind' => 'couple', 'people' => [$this->sam->ulid]])->assertSessionHasErrors('people');   // not twice
        $couple = PatientGroup::sole();

        $this->postJson('/patients/lookup', ['search' => 'alex'])->assertJsonPath('0.groups.0', ['ulid' => $couple->ulid, 'name' => 'Alex & Sam Rivera', 'kind' => 'Couple', 'audience' => 'couple', 'type' => null]);
        $this->post('/appointments', [
            'patient' => $this->alex->ulid, 'group' => $couple->ulid, 'type' => 'CPL', 'provider' => $this->provider->ulid, 'location' => $this->location->ulid,
            'starts_at' => CarbonImmutable::parse('2027-03-02 09:00', 'America/New_York')->toIso8601String(), 'visit_mode' => 'in_person',
        ])->assertSessionHas('success');
        $session = Appointment::sole();
        $this->assertSame($couple->id, $session->patient_group_id);
        $this->post('/appointments', [   // a couple's type is never one person's session
            'patient' => $this->alex->ulid, 'type' => 'CPL', 'provider' => $this->provider->ulid, 'location' => $this->location->ulid,
            'starts_at' => CarbonImmutable::parse('2027-03-03 09:00', 'America/New_York')->toIso8601String(), 'visit_mode' => 'in_person',
        ])->assertSessionHasErrors(['type' => "Couples session is for a couple: pick who's coming."]);

        $this->get("/appointments/calendar?view=week&location={$this->location->ulid}&provider={$this->provider->ulid}")
            ->assertInertia(fn (Assert $page) => $page->where('appointments.0.patient', 'Alex & Sam Rivera')->where('appointments.0.initials', 'A&S')->where('appointments.0.together', 'Couple'));
        // both are in it: the partner's chart lists the session, marked, and the couple with its next one
        $this->assertEqualsCanonicalizing([$this->alex->id, $this->sam->id], $session->attendees()->pluck('patient_id')->all());
        $this->get("/patients/{$this->sam->ulid}")->assertInertia(fn (Assert $page) => $page
            ->where('upcoming.0.ulid', $session->ulid)
            ->where('upcoming.0.together', 'with Alex')
            ->where('groups.0.name', 'Alex & Sam Rivera')
            ->where('groups.0.ended', null));
        $this->get("/patients/together/{$couple->ulid}")->assertInertia(fn (Assert $page) => $page
            ->component('patients/Together')
            ->where('group.members.0.is_main', true)
            ->where('upcoming.0.ulid', $session->ulid));

        // someone not in the couple can't be its booking
        $other = Patient::factory()->for($this->clinic)->create(['status' => 'active']);
        $this->post('/appointments', [
            'patient' => $other->ulid, 'group' => $couple->ulid, 'type' => 'CPL', 'provider' => $this->provider->ulid, 'location' => $this->location->ulid,
            'starts_at' => CarbonImmutable::parse('2027-03-02 11:00', 'America/New_York')->toIso8601String(), 'visit_mode' => 'in_person',
        ])->assertSessionHasErrors('group');
    }

    public function test_a_therapist_can_find_people_to_see_together_without_booking_rights(): void
    {
        $this->signInToClinic($this->clinic, 'provider');
        $this->postJson('/patients/lookup', ['search' => 'sam'])->assertOk()->assertJsonPath('0.ulid', $this->sam->ulid);
    }

    public function test_the_database_keeps_a_group_session_to_one_of_its_people(): void
    {
        $couple = PatientGroup::factory()->of($this->alex, $this->sam)->create();
        $stranger = Patient::factory()->for($this->clinic)->create();

        $this->expectException(QueryException::class);
        DB::transaction(fn () => Appointment::factory()->for($this->clinic)->create(['patient_id' => $stranger->id, 'patient_group_id' => $couple->id]));
    }

    public function test_notes_of_sessions_together_and_alone_are_never_shown_beside_each_other(): void
    {
        $this->signInToClinic($this->clinic, 'provider');
        $this->provider->update(['user_id' => auth()->id()]);
        $couple = PatientGroup::factory()->of($this->alex, $this->sam)->create();
        $samAlone = $this->signedNote($this->sam, -10, null, 'Sam on their own');
        $together = $this->signedNote($this->alex, -7, $couple, 'Both of them');
        $alexAlone = $this->signedNote($this->alex, -5, null, 'Alex on their own');
        $next = $this->visit($this->alex, -1, $couple);

        $this->get("/visits/{$next->ulid}/note")->assertInertia(fn (Assert $page) => $page
            ->where('client.name', 'Alex & Sam Rivera')
            ->where('visit.together', 'Couple')
            ->where('visit.session', 2)
            ->has('earlier', 1)
            ->where('earlier.0.content.data', 'Both of them'));   // never Sam's or Alex's own sessions

        $alone = $this->visit($this->alex, -1);
        $this->get("/visits/{$alone->ulid}/note")->assertInertia(fn (Assert $page) => $page->has('earlier', 1)->where('earlier.0.content.data', 'Alex on their own'));
        // the chart shows the notes of their own sessions; one together has its note on the couple's page (never Sam's own)
        $this->get("/patients/{$this->alex->ulid}")->assertInertia(fn (Assert $page) => $page
            ->where('past', fn ($past) => collect($past)->mapWithKeys(fn ($session) => [$session['ulid'] => $session['note']['value'] ?? null])->filter()->all() === [$alone->ulid => 'due', $alexAlone->appointment->ulid => 'signed'])
            ->where('past', fn ($past) => collect($past)->firstWhere('ulid', $together->appointment->ulid)['group'] === $couple->ulid)
            // the chart's notes card: Alex's own session only, never the couple's or Sam's
            ->where('notes.latest.visit', $alexAlone->appointment->ulid)
            ->where('notes.latest.sections.0.text', 'Alex on their own')
            ->where('notes.due.next.ulid', $alone->ulid));
        $this->get("/patients/together/{$couple->ulid}")->assertInertia(fn (Assert $page) => $page
            ->where('past', fn ($past) => collect($past)->pluck('ulid')->sort()->values()->all() === collect([$together->appointment->ulid, $next->ulid])->sort()->values()->all())
            ->where('past', fn ($past) => collect($past)->firstWhere('ulid', $together->appointment->ulid)['note']['value'] === 'signed'));
        $this->assertNotNull($samAlone);
    }

    public function test_seeing_them_apart_waits_for_their_sessions_ahead_and_ends_their_bookings(): void
    {
        $couple = PatientGroup::factory()->of($this->alex, $this->sam)->create();
        $ahead = $this->visit($this->alex, 3, $couple, AppointmentStatus::Confirmed);

        $this->delete("/patients/together/{$couple->ulid}")->assertSessionHasErrors('group');
        $ahead->update(['status' => AppointmentStatus::Cancelled, 'cancelled_at' => now()]);
        $this->delete("/patients/together/{$couple->ulid}")->assertSessionHas('success');
        $this->assertNotNull($couple->fresh()->ended_on);
        $this->delete("/patients/together/{$couple->ulid}")->assertSessionHasErrors('group');   // ended already
        // and the database books nothing more for them, whoever tries
        $this->expectException(QueryException::class);
        $this->visit($this->alex, 5, $couple, AppointmentStatus::Confirmed);
    }

    public function test_a_merge_keeps_the_couple_and_counts_each_person_once(): void
    {
        $couple = PatientGroup::factory()->of($this->alex, $this->sam)->create();

        // Sam had a second chart, in the same couple: merged, the couple names Sam once and keeps its sessions
        $samAgain = Patient::factory()->for($this->clinic)->create(['first_name' => 'Sam', 'last_name' => 'Rivera']);
        $couple->addPeople([$samAgain->id]);
        $both = $this->visit($this->alex, -2, $couple);   // Sam is in it twice: once per chart
        app(MergePatients::class)->handle($this->sam, $samAgain);
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        $this->assertEqualsCanonicalizing([$this->alex->id, $this->sam->id], $couple->members()->pluck('patients.id')->all());
        $this->assertSame(1, $couple->appointments()->count());
        $this->assertEqualsCanonicalizing([$this->alex->id, $this->sam->id], $both->attendees()->pluck('patient_id')->all());   // counted once
    }

    public function test_each_partner_is_seen_by_coming_and_one_who_didnt_come_is_marked(): void
    {
        $couple = PatientGroup::factory()->of($this->alex, $this->sam)->create();
        $held = $this->visit($this->alex, -3, $couple, AppointmentStatus::Confirmed);
        $held->update(['status' => AppointmentStatus::Completed, 'completed_at' => now()]);   // held: both came (the database marks them)

        $this->assertTrue(Patient::whereKey($this->sam->id)->hasBeenSeen()->exists());
        $this->assertNotNull(Patient::whereKey($this->sam->id)->withSessionDates()->first()->last_session_at);

        // Sam didn't come after all: marked from the calendar, and no longer counted as seen
        $this->patch("/appointments/{$held->ulid}/attendance", ['person' => $this->sam->ulid, 'attendance' => 'absent'])->assertSessionHas('success', "Sam Rivera: didn't come.");
        $this->assertFalse(Patient::whereKey($this->sam->id)->hasBeenSeen()->exists());
        $this->get("/patients/{$this->sam->ulid}")->assertInertia(fn (Assert $page) => $page->where('past.0.missed', true)->where('glance.no_shows', 1));
        $this->get("/patients/together/{$couple->ulid}")->assertInertia(fn (Assert $page) => $page->where('past.0.absent', ['Sam']));

        // only a held session with others is marked this way
        $alone = $this->visit($this->alex, -2);
        $this->patch("/appointments/{$alone->ulid}/attendance", ['person' => $this->alex->ulid, 'attendance' => 'absent'])->assertStatus(409);

        // a couple stays two; someone who joins a family is expected at its sessions still ahead (the database adds them)
        $kid = Patient::factory()->for($this->clinic)->create(['first_name' => 'Kai', 'last_name' => 'Rivera', 'status' => 'active']);
        $this->post("/patients/together/{$couple->ulid}/members", ['person' => $kid->ulid])->assertSessionHasErrors('person');
        $family = PatientGroup::factory()->family()->of($this->alex, $this->sam)->create();
        $past = $this->visit($this->alex, -1, $family);
        $ahead = $this->visit($this->alex, 4, $family, AppointmentStatus::Confirmed);
        $this->post("/patients/together/{$family->ulid}/members", ['person' => $kid->ulid])->assertSessionHas('success');
        $this->assertTrue($ahead->attendees()->where('patient_id', $kid->id)->exists());
        $this->assertFalse($past->attendees()->where('patient_id', $kid->id)->exists());
    }

    public function test_the_database_keeps_attendance_with_the_session_whatever_changes_it(): void
    {
        $couple = PatientGroup::factory()->of($this->alex, $this->sam)->create();
        $session = $this->visit($this->alex, -1, $couple, AppointmentStatus::NoShow);
        $attendance = fn () => $session->attendees()->pluck('attendance')->map->value->unique()->values()->all();
        $this->assertSame(['absent'], $attendance());

        $session->update(['status' => AppointmentStatus::Completed, 'completed_at' => now()]);   // a no-show corrected
        $this->assertSame(['attended'], $attendance());
        $session->update(['status' => AppointmentStatus::Cancelled, 'cancelled_at' => now()]);
        $this->assertSame(['cancelled'], $attendance());

        // booked from the partner's side, the session's contact is still the couple's main contact
        $this->post('/appointments', [
            'patient' => $this->sam->ulid, 'group' => $couple->ulid, 'type' => 'CPL', 'provider' => $this->provider->ulid, 'location' => $this->location->ulid,
            'starts_at' => CarbonImmutable::parse('2027-03-03 09:00', 'America/New_York')->toIso8601String(), 'visit_mode' => 'in_person',
        ])->assertSessionHas('success');
        $this->assertSame($this->alex->id, Appointment::latest('id')->first()->patient_id);

        // and a session never moves to another group
        $other = PatientGroup::factory()->of($this->alex, Patient::factory()->for($this->clinic)->create())->create();
        $this->expectException(QueryException::class);
        $session->update(['patient_group_id' => $other->id]);
    }

    public function test_each_person_is_reminded_with_their_own_link_and_only_the_main_contact_calls_it_off(): void
    {
        $sent = collect();
        $this->mock(SmsService::class)->shouldReceive('send')->andReturnUsing(function (int $organizationId, string $to, string $body) use ($sent) {
            $sent->push(['to' => $to, 'body' => $body]);

            return 'sms-'.$sent->count();
        });
        $this->alex->phones->each->update(['number' => '+12125550101', 'can_receive_sms' => true]);
        $this->sam->phones->each->update(['number' => '+12125550102', 'can_receive_sms' => true]);
        $couple = PatientGroup::factory()->of($this->alex, $this->sam)->create();
        $this->post('/appointments', [
            'patient' => $this->alex->ulid, 'group' => $couple->ulid, 'type' => 'CPL', 'provider' => $this->provider->ulid, 'location' => $this->location->ulid,
            'starts_at' => CarbonImmutable::parse('2027-03-02 09:00', 'America/New_York')->toIso8601String(), 'visit_mode' => 'in_person',
        ])->assertSessionHas('success');
        $session = Appointment::sole();

        $this->travelTo(CarbonImmutable::parse('2027-03-01 09:30', 'America/New_York'));   // a day before: the reminder is due
        $sent->splice(0);
        $this->artisan('appointments:send-reminders')->assertSuccessful();
        $this->assertEqualsCanonicalizing([$this->alex->id, $this->sam->id], $session->reminders()->sole()->recipients()->pluck('patient_id')->all());
        [$alexLink, $samLink] = collect(['+12125550101', '+12125550102'])->map(fn (string $phone) => '/v/'.Str::match('#/v/([A-Za-z0-9]{40})#', $sent->firstWhere('to', $phone)['body']));

        // the partner confirms they're coming, but can't call off the session for both
        $this->get($samLink)->assertInertia(fn (Assert $page) => $page->where('visit.first_name', 'Sam')->where('visit.can_cancel', false)->where('visit.can_move', false));
        $this->post("{$samLink}/cancel")->assertStatus(409);

        // the main contact can, and the partner is told
        $sent->splice(0);
        $this->post("{$alexLink}/cancel")->assertSessionHas('success');
        $this->assertSame(AppointmentStatus::Cancelled, $session->fresh()->status);
        $this->assertSame(['+12125550102'], $sent->pluck('to')->all());
        $this->assertStringContainsString('Your appointment Tue, Mar 2 at 9:00 AM is cancelled', $sent->first()['body']);
    }

    public function test_the_database_reads_attendance_from_the_same_rule_as_the_code(): void
    {
        foreach (AppointmentStatus::cases() as $status) {
            $this->assertSame($status->attendance()->value, DB::selectOne('select scheduling_pkg.attendance_for(?) as a', [$status->value])->a, $status->value);
        }
    }

    public function test_the_database_keeps_each_session_to_its_own_people(): void
    {
        $couple = PatientGroup::factory()->of($this->alex, $this->sam)->create();
        $alone = $this->visit($this->alex, 2, null, AppointmentStatus::Confirmed);
        $together = $this->visit($this->alex, 3, $couple, AppointmentStatus::Confirmed);
        $stranger = Patient::factory()->for($this->clinic)->create();
        $refused = function (callable $write) {
            try {
                DB::transaction(function () use ($write) {
                    $write();
                    DB::statement('SET CONSTRAINTS ALL IMMEDIATE');   // what a commit checks
                });
            } catch (QueryException) {
                return true;
            }

            return false;
        };

        $this->assertTrue($refused(fn () => $alone->attendees()->create(['patient_id' => $this->sam->id])));          // someone else in an individual session
        $this->assertTrue($refused(fn () => $together->attendees()->create(['patient_id' => $stranger->id])));       // someone outside the couple
        $this->assertTrue($refused(fn () => $couple->members()->detach($this->sam->id)));                            // leaving while in its sessions
    }

    private function visit(Patient $who, int $daysFromNow, ?PatientGroup $group = null, AppointmentStatus $status = AppointmentStatus::Completed): Appointment
    {
        static $hour = 0;
        $at = now()->addDays($daysFromNow)->startOfDay()->addHours(13 + $hour++ % 8);

        return Appointment::factory()->for($this->clinic)->create([
            'patient_id' => $who->id, 'patient_group_id' => $group?->id, 'provider_id' => $this->provider->id, 'location_id' => $this->location->id,
            'starts_at' => $at, 'ends_at' => $at->copy()->addHour(), 'status' => $status,
            'completed_at' => $status === AppointmentStatus::Completed ? $at->copy()->addHour() : null,
        ]);
    }

    private function signedNote(Patient $who, int $daysAgo, ?PatientGroup $group, string $text): ProgressNote
    {
        $visit = $this->visit($who, $daysAgo, $group);

        return ProgressNote::create([
            'organization_id' => $this->clinic->id, 'appointment_id' => $visit->id, 'patient_id' => $who->id, 'provider_id' => $this->provider->id, 'format' => 'dap',
            'content' => ['data' => $text, 'assessment' => 'x', 'plan' => 'y'], 'signed_at' => now(), 'signed_by_user_id' => auth()->id(),
        ]);
    }
}
