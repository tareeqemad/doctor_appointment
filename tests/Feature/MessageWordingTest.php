<?php

namespace Tests\Feature;

use App\Enums\BlockType;
use App\Enums\MessageKind;
use App\Enums\MessagePrivacy;
use App\Enums\PlatformRole;
use App\Models\AppointmentType;
use App\Models\Location;
use App\Models\MessageWording;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientMessage;
use App\Models\PlatformMessageWording;
use App\Models\PlatformStaff;
use App\Models\Provider;
use App\Models\ScheduleTemplate;
use App\Models\User;
use App\Support\Messaging\MessageWords;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** What each message says: the platform suggests, a clinic may write its own, and privacy always has the last word. */
class MessageWordingTest extends TestCase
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
        $this->clinic = Organization::factory()->create(['name' => 'Calm Mind']);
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
        $this->book('2027-03-02 10:00');   // their first: the sessions after it are "booked"
    }

    private function book(string $local = '2027-03-03 10:00'): string
    {
        $this->post('/appointments', [
            'patient' => $this->client->ulid, 'type' => 'THERAPY', 'provider' => $this->provider->ulid, 'location' => $this->location->ulid,
            'starts_at' => CarbonImmutable::parse($local, 'America/Denver')->toIso8601String(), 'visit_mode' => 'telehealth',
        ])->assertSessionHasNoErrors();

        return PatientMessage::latest('id')->first()->body;
    }

    /** @return array<string, mixed> the clinic's row for a kind, as Settings → Message wording shows it */
    private function row(MessageKind $kind): array
    {
        return collect($this->get('/settings/messages')->viewData('page')['props']['messages'])->firstWhere('kind', $kind->value);
    }

    private function write(MessageKind $kind, string $body, string $subject = 'Booked'): TestResponse
    {
        return $this->put("/settings/messages/{$kind->value}", ['subject' => $subject, 'body' => $body, 'seen' => $this->row($kind)['seen']]);
    }

    public function test_a_clinic_writes_its_own_words_and_privacy_still_decides_what_they_say(): void
    {
        $this->write(MessageKind::Booked, 'See you {when} {with_provider}! Bring a coffee.')->assertSessionHasNoErrors();
        $this->assertSame('own', $this->row(MessageKind::Booked)['status']['value']);

        $this->assertStringStartsWith('Calm Mind: See you Wed, Mar 3 at 10:00 AM! Bring a coffee. Details or changes: http', $this->book());   // discreet: no provider

        $this->client->update(['message_privacy' => MessagePrivacy::Detailed]);
        $this->assertStringStartsWith('Calm Mind: Hi Jordan. See you Thu, Mar 4 at 10:00 AM with Dana Hart! Bring a coffee. Video: https://zoom.us/j/42 Details or changes: http', $this->book('2027-03-04 10:00'));
    }

    public function test_only_words_a_message_can_fill_in_and_never_a_link(): void
    {
        $this->write(MessageKind::Booked, 'Hi {name}, see you soon at https://example.com')
            ->assertSessionHasErrors(['body' => "{name} isn't something a message can fill in."]);
        $errors = session('errors')->get('body');
        $this->assertContains("The message needs {when}: it's what the message is about.", $errors);
        $this->assertContains('Leave links out: every message ends with its own private link.', $errors);
        $this->assertSame(0, MessageWording::count());
    }

    public function test_a_change_to_the_suggestion_reaches_clinics_that_kept_it_and_tells_the_others(): void
    {
        PlatformMessageWording::create(['kind' => MessageKind::Reminder, 'version' => 1, 'subject' => 'Coming up', 'body' => 'Just a note: your {visit} is {when}.']);
        $this->assertSame('suggested', $this->row(MessageKind::Reminder)['status']['value']);
        $this->assertStringStartsWith('Calm Mind: Just a note: your appointment is Tue, Mar 2 at 9:00 AM.', $this->row(MessageKind::Reminder)['example']);

        $this->write(MessageKind::Booked, 'Booked: {when}.')->assertSessionHasNoErrors();
        PlatformMessageWording::create(['kind' => MessageKind::Booked, 'version' => 1, 'subject' => 'Booked', 'body' => 'All set for {when}.']);
        $this->assertSame('suggestion_changed', $this->row(MessageKind::Booked)['status']['value']);
        $this->assertStringStartsWith('Calm Mind: Booked: Wed, Mar 3 at 10:00 AM.', $this->book());   // theirs stay until they choose

        $this->post('/settings/messages/booked/keep')->assertSessionHas('success');
        $this->assertSame('own', $this->row(MessageKind::Booked)['status']['value']);
    }

    public function test_words_that_match_the_suggestion_follow_it_again(): void
    {
        $this->write(MessageKind::Booked, 'Booked: {when}.');
        $suggested = MessageKind::Booked->builtIn();

        $this->write(MessageKind::Booked, $suggested['body'], $suggested['subject'])->assertSessionHas('success', 'These are the suggested words: back to the suggestion.');
        $this->assertSame(0, MessageWording::count());

        $this->write(MessageKind::Booked, 'Booked: {when}.');
        $this->delete('/settings/messages/booked')->assertSessionHas('success');
        $this->assertSame('suggested', $this->row(MessageKind::Booked)['status']['value']);
    }

    public function test_someone_elses_change_meanwhile_is_never_overwritten(): void
    {
        $seen = $this->row(MessageKind::Booked)['seen'];
        $this->write(MessageKind::Booked, 'Booked: {when}.');

        $this->put('/settings/messages/booked', ['subject' => 'Booked', 'body' => 'Mine: {when}.', 'seen' => $seen])->assertSessionHasErrors('seen');
        $this->assertSame('Booked: {when}.', MessageWording::sole()->body);
    }

    public function test_the_preview_shows_each_level_and_what_the_text_costs(): void
    {
        $preview = $this->postJson('/settings/messages/preview', ['kind' => 'cancelled', 'subject' => '{visit} cancelled', 'body' => 'Sorry, we can’t see you {when} {with_provider}. Please call us at {clinic_phone}.'])->assertOk()->json();

        $this->assertSame([], $preview['problems']);
        $this->assertSame('Calm Mind: Sorry, we can’t see you Tue, Mar 2 at 9:00 AM. Please call us at (801) 555-0100.', $preview['levels'][0]['text']);
        $this->assertSame('Calm Mind: Session cancelled', $preview['levels'][1]['subject']);
        $this->assertSame(['’'], $preview['levels'][0]['segments']['unicode']);   // a curly apostrophe: 70 characters a text
        $this->assertSame(2, $preview['levels'][2]['segments']['parts']);
    }

    public function test_each_fact_fills_in_as_a_whole_phrase_whatever_the_facts(): void
    {
        $facts = [...MessageWords::SAMPLE, 'phone' => null, 'visit' => 'session', 'a_visit' => 'a session', 'visits' => 'sessions'];
        $words = ['subject' => 'x', 'body' => 'You have {a_visit} {when} {with_provider}. Questions? {Call_us}.'];

        $this->assertSame('You have an appointment Tue, Mar 2 at 9:00 AM. Questions? Call us.', MessageWords::compose(MessageKind::Booked, $words, MessagePrivacy::Discreet, $facts)['body']);
        $this->assertSame('You have a session Tue, Mar 2 at 9:00 AM with Dana Hart. Questions? Call us.', MessageWords::compose(MessageKind::Booked, $words, MessagePrivacy::Standard, $facts)['body']);
        $this->assertContains('Put a space between two facts: {when} {with_provider}.', MessageWords::problems(MessageKind::Booked, 'x', 'See you {when}{with_provider}.'));
    }

    public function test_the_platform_owner_saves_a_new_version_and_no_one_else_can(): void
    {
        $support = User::factory()->create();
        PlatformStaff::create(['user_id' => $support->id, 'role' => PlatformRole::Support]);
        $this->actingAs($support)->get('/platform/messages')->assertForbidden();

        $owner = User::factory()->create(['name' => 'Tareq']);
        PlatformStaff::create(['user_id' => $owner->id, 'role' => PlatformRole::Owner]);
        $this->actingAs($owner);
        MessageWording::create(['organization_id' => $this->clinic->id, 'kind' => MessageKind::Booked, 'subject' => 'Booked', 'body' => 'Booked: {when}.']);

        $this->get('/platform/messages')->assertOk()->assertInertia(fn (Assert $page) => $page->where('messages.0.kind', 'booked')->where('messages.0.version', 0)->where('messages.0.own_clinics', 1));
        $this->put('/platform/messages/booked', ['subject' => 'Booked', 'body' => 'All set for {when}.', 'seen' => '0'])->assertSessionHas('success');
        $this->put('/platform/messages/booked', ['subject' => 'Booked', 'body' => 'Set for {when}.', 'seen' => '0'])->assertSessionHasErrors(['seen' => 'Tareq saved new words meanwhile. Close this, look at them, then make your change again.']);
        $this->put('/platform/messages/booked', ['subject' => 'Booked', 'body' => 'All set for {when}.', 'seen' => '1'])->assertSessionHas('success', 'Nothing changed: these are the words clinics already get.');

        $this->get('/platform/messages?kind=booked')->assertInertia(fn (Assert $page) => $page->missing('versions')   // loaded when the editor opens
            ->reloadOnly('versions', fn (Assert $reload) => $reload->where('versions.0.by', 'Tareq')->where('versions.1.version', 0)));
        $this->assertSame(1, PlatformMessageWording::count());
    }
}
