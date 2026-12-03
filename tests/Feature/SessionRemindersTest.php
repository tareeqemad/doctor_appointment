<?php

namespace Tests\Feature;

use App\Enums\BlockType;
use App\Enums\MessageStatus;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientMessage;
use App\Models\Provider;
use App\Models\ScheduleTemplate;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** A session's reminders: ahead of it, and for a video session, the way in minutes before; a first session says so. */
class SessionRemindersTest extends TestCase
{
    use RefreshDatabase;

    private Organization $clinic;

    private Location $location;

    private Provider $provider;

    private Patient $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2027-03-01 16:00', 'UTC'));
        $this->clinic = Organization::factory()->create(['name' => 'The Wise Mind Group']);
        $this->signInToClinic($this->clinic);
        $this->setOrganizationSettings($this->clinic, ['visit_term' => 'session']);
        $this->location = Location::factory()->for($this->clinic)->create(['timezone' => 'America/Denver', 'phone' => '+18015550100']);
        $this->provider = Provider::factory()->for($this->clinic)->create(['first_name' => 'Dana', 'last_name' => 'Hart', 'telehealth_url' => 'https://zoom.us/j/42']);
        $this->provider->locations()->attach($this->location->id, ['organization_id' => $this->clinic->id]);
        $type = AppointmentType::factory()->for($this->clinic)->create(['code' => 'THERAPY', 'default_duration_minutes' => 50, 'allowed_visit_mode' => 'either']);
        $type->providers()->attach($this->provider->id, ['organization_id' => $this->clinic->id]);
        $week = ScheduleTemplate::factory()->create(['organization_id' => $this->clinic->id, 'provider_id' => $this->provider->id, 'location_id' => $this->location->id, 'starts_on' => '2027-02-28']);
        foreach (range(1, 5) as $day) {
            $week->blocks()->create(['organization_id' => $this->clinic->id, 'day_of_week' => $day, 'start_time' => '09:00', 'end_time' => '17:00', 'block_type' => BlockType::Open]);
        }
        $this->client = Patient::factory()->for($this->clinic)->create(['first_name' => 'Jordan']);
        $this->client->phones()->update(['can_receive_sms' => true]);
    }

    private function book(string $local = '2027-03-03 10:00', string $mode = 'telehealth'): Appointment
    {
        $this->post('/appointments', [
            'patient' => $this->client->ulid, 'type' => 'THERAPY', 'provider' => $this->provider->ulid, 'location' => $this->location->ulid,
            'starts_at' => CarbonImmutable::parse($local, 'America/Denver')->toIso8601String(), 'visit_mode' => $mode,
        ])->assertSessionHasNoErrors();

        return Appointment::latest('id')->first();
    }

    public function test_a_video_session_is_reminded_ahead_and_again_minutes_before_to_join(): void
    {
        $video = $this->book('2027-03-03 10:00', 'telehealth');
        $inPerson = $this->book('2027-03-04 10:00', 'in_person');

        $this->assertSame(['ahead', 'join'], $video->reminders()->orderBy('scheduled_at')->get()->map(fn ($r) => $r->kind->value)->all());
        $this->assertTrue($video->reminders()->where('kind', 'join')->sole()->scheduled_at->equalTo($video->starts_at->copy()->subMinutes(10)));
        $this->assertSame(['ahead'], $inPerson->reminders()->get()->map(fn ($r) => $r->kind->value)->all());

        $this->travelTo($video->starts_at->copy()->subMinutes(10));
        $this->artisan('appointments:send-reminders')->assertSuccessful();

        $join = PatientMessage::latest('id')->first();
        $this->assertStringStartsWith("The Wise Mind Group: Your appointment starts at 10:00 AM. Join from your link when you're ready. Join: http", $join->body);
        $this->assertSame(MessageStatus::Sent, $join->status);   // now: it's the session's own time
    }

    public function test_reminders_turned_off_means_no_join_message_either(): void
    {
        $this->setOrganizationSettings($this->clinic, ['reminder_hours' => 0]);

        $this->assertSame(0, $this->book()->reminders()->count());
    }

    public function test_a_first_session_says_so_and_its_page_says_what_to_expect(): void
    {
        $first = $this->book('2027-03-03 10:00');
        $this->book('2027-03-10 10:00');

        $messages = PatientMessage::orderBy('id')->pluck('body');
        $this->assertStringContainsString('You have your first appointment Wed, Mar 3 at 10:00 AM. Your link has what to expect.', $messages[0]);
        $this->assertStringContainsString('You have an appointment Wed, Mar 10 at 10:00 AM.', $messages[1]);   // the next is just booked

        preg_match('#/v/([A-Za-z0-9]{40})#', $messages[0], $token);
        auth()->logout();
        $this->get("/v/{$token[1]}")->assertInertia(fn (Assert $page) => $page->where('visit.is_first', true)->where('visit.forms_waiting', 0));
        $this->assertTrue($first->is_new_patient);
    }
}
