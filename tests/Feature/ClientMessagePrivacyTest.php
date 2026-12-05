<?php

namespace Tests\Feature;

use App\Actions\Settings\InstallDefaultConstants;
use App\Enums\BlockType;
use App\Enums\MessagePrivacy;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\Location;
use App\Models\Organization;
use App\Models\OrganizationSettings;
use App\Models\Patient;
use App\Models\PatientMessage;
use App\Models\Provider;
use App\Models\ScheduleTemplate;
use App\Support\Messaging\CalendarEntry;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** What a client's messages say: discreet unless the clinic or the client chose more; never more than that. */
class ClientMessagePrivacyTest extends TestCase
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

    public function test_by_default_a_message_says_only_the_day_and_time_and_the_calendar_no_more(): void
    {
        $visit = $this->book();

        $text = PatientMessage::sole()->body;
        $this->assertStringStartsWith('The Wise Mind Group: You have your first appointment Wed, Mar 3 at 10:00 AM. Your link has what to expect. Details or changes: http', $text);
        foreach (['Hart', 'session', 'zoom'] as $telling) {
            $this->assertStringNotContainsString($telling, $text);
        }
        $calendar = CalendarEntry::for($visit, MessagePrivacy::Discreet);
        $this->assertStringContainsString('SUMMARY:Appointment', $calendar);
        $this->assertStringNotContainsString('LOCATION', $calendar);
    }

    public function test_a_plain_message_name_replaces_the_clinics_name(): void
    {
        $this->setOrganizationSettings($this->clinic, ['message_name' => 'WMG']);
        $this->book();

        $this->assertStringStartsWith('WMG: You have your first appointment', PatientMessage::sole()->body);
    }

    public function test_a_client_who_asks_for_more_gets_who_its_with_and_in_detail_their_name_and_the_video_room(): void
    {
        $this->patch("/patients/{$this->client->ulid}/message-privacy", ['message_privacy' => 'standard'])->assertSessionHas('success');
        $this->book('2027-03-03 10:00');
        $this->assertStringContainsString('You have your first session Wed, Mar 3 at 10:00 AM with Dana Hart.', PatientMessage::latest('id')->first()->body);

        $this->patch("/patients/{$this->client->ulid}/message-privacy", ['message_privacy' => 'detailed']);
        $visit = $this->book('2027-03-04 10:00');
        $this->assertStringContainsString('Hi Jordan. You have a session Thu, Mar 4 at 10:00 AM with Dana Hart. Video: https://zoom.us/j/42', PatientMessage::latest('id')->first()->body);
        $this->assertStringContainsString('SUMMARY:Session with Dana Hart', CalendarEntry::for($visit, MessagePrivacy::Detailed));

        $this->patch("/patients/{$this->client->ulid}/message-privacy", ['message_privacy' => '']);   // back to the clinic's way
        $this->assertNull($this->client->fresh()->message_privacy);
        $this->assertSame(MessagePrivacy::Discreet, $this->client->fresh()->messagePrivacy());
    }

    public function test_a_cancellation_by_the_clinic_gives_its_number_to_call(): void
    {
        $visit = $this->book();
        (new InstallDefaultConstants)->handle($this->clinic);

        $this->patch("/appointments/{$visit->ulid}/status", ['status' => 'cancelled', 'cancelled_by' => 'clinic', 'cancellation_reason' => constant_codes('cancellation_reasons')[0]]);

        $this->assertStringContainsString("We're sorry, we need to cancel your appointment Wed, Mar 3 at 10:00 AM. Please call us at (801) 555-0100 and we'll find a new time.", PatientMessage::latest('id')->first()->body);
    }

    public function test_settings_show_each_level_as_a_client_reads_it_and_save_the_clinics_way(): void
    {
        $this->get('/settings/texts')->assertInertia(fn (Assert $page) => $page
            ->where('values.message_privacy', 'discreet')
            ->where('privacyLevels.0.booked', 'The Wise Mind Group: You have an appointment Tue, Mar 2 at 9:00 AM. Details or changes: [link] Reply STOP to opt out.')
            ->where('privacyLevels.2.booked', 'The Wise Mind Group: Hi Jordan. You have a session Tue, Mar 2 at 9:00 AM with Dana Hart. Video: https://zoom.us/j/123 Details or changes: [link] Reply STOP to opt out.'));

        $settings = OrganizationSettings::for($this->clinic->id);
        $page = fn () => $this->get('/settings/texts')->viewData('page')['props'];
        $this->patch('/settings/texts', [...$page()['values'], 'message_name' => 'WMG <script>', 'version' => $page()['version']])->assertSessionHasErrors('message_name');
        $this->patch('/settings/texts', [...$page()['values'], 'message_privacy' => 'standard', 'message_name' => 'WMG', 'version' => $page()['version']])->assertSessionHasNoErrors();
        $this->assertSame([MessagePrivacy::Standard, 'WMG'], [$settings->fresh()->message_privacy, $settings->fresh()->message_name]);
    }

    public function test_a_discreet_clients_link_shows_who_and_where_only_after_their_date_of_birth(): void
    {
        $this->book();
        $this->book('2027-03-10 10:00');
        [$link, $nextLink] = PatientMessage::orderBy('id')->pluck('body')->map(fn (string $body) => preg_match('#/v/[A-Za-z0-9]{40}#', $body, $found) ? $found[0] : null)->all();
        auth()->logout();

        $this->get($link)->assertInertia(fn (Assert $page) => $page->where('visit.details_locked', true)->where('visit.with', null)->where('visit.video', null)->where('visit.when', 'Wednesday, March 3 at 10:00 AM'));
        $this->post("{$link}/unlock", ['date_of_birth' => '1900-01-01'])->assertSessionHasErrors('date_of_birth');
        $this->post("{$link}/unlock", ['date_of_birth' => $this->client->date_of_birth->toDateString()])->assertSessionHasNoErrors();
        $this->get($link)->assertInertia(fn (Assert $page) => $page->where('visit.details_locked', false)->where('visit.with', fn ($with) => str_contains($with, 'Hart'))->where('visit.video.video_url', 'https://zoom.us/j/42'));
        $this->get($nextLink)->assertInertia(fn (Assert $page) => $page->where('visit.details_locked', false));   // the same person, in the same browser
    }

    public function test_a_client_who_chose_more_sees_the_details_at_once(): void
    {
        $this->client->update(['message_privacy' => MessagePrivacy::Standard]);
        $this->book();
        preg_match('#/v/([A-Za-z0-9]{40})#', PatientMessage::sole()->body, $token);
        auth()->logout();

        $this->get("/v/{$token[1]}")->assertInertia(fn (Assert $page) => $page->where('visit.details_locked', false));
    }
}
