<?php

namespace Tests\Feature;

use App\Actions\Settings\InstallDefaultConstants;
use App\Enums\BlockType;
use App\Enums\Channel;
use App\Enums\ConsentType;
use App\Enums\MessageStatus;
use App\Enums\TaskType;
use App\Mail\PatientEmail;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\FormTemplate;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientMessage;
use App\Models\Provider;
use App\Models\ScheduleTemplate;
use App\Models\Task;
use App\Support\Messaging\CalendarEntry;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Clients who agreed to the clinic's emails get by email what others get by text, with the session's calendar entry. */
class ClientEmailsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $clinic;

    private Location $location;

    private Provider $provider;

    private Patient $client;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->travelTo(CarbonImmutable::parse('2027-03-01 16:00', 'UTC'));   // 9 AM in Utah: within the clinic's hours
        $this->clinic = Organization::factory()->create(['name' => 'Calm Mind']);
        $this->signInToClinic($this->clinic);
        $this->location = Location::factory()->for($this->clinic)->create(['timezone' => 'America/Denver']);
        $this->provider = Provider::factory()->for($this->clinic)->create(['first_name' => 'Dana', 'last_name' => 'Hart']);
        $this->provider->locations()->attach($this->location->id, ['organization_id' => $this->clinic->id]);
        $type = AppointmentType::factory()->for($this->clinic)->create(['code' => 'THERAPY', 'default_duration_minutes' => 50]);
        $type->providers()->attach($this->provider->id, ['organization_id' => $this->clinic->id]);
        $week = ScheduleTemplate::factory()->create(['organization_id' => $this->clinic->id, 'provider_id' => $this->provider->id, 'location_id' => $this->location->id, 'starts_on' => '2027-02-28']);
        foreach (range(1, 5) as $day) {
            $week->blocks()->create(['organization_id' => $this->clinic->id, 'day_of_week' => $day, 'start_time' => '09:00', 'end_time' => '17:00', 'block_type' => BlockType::Open]);
        }

        (new InstallDefaultConstants)->handle($this->clinic);   // its cancellation reasons
        $this->client = Patient::factory()->for($this->clinic)->create(['first_name' => 'Jordan']);
        $this->client->phones()->update(['can_receive_sms' => false]);   // no texts: imported, no consent
    }

    private function agreeToEmail(bool $insteadOfTexts = false): void
    {
        $this->post("/patients/{$this->client->ulid}/email-consent", ['email' => 'Jordan@Example.com', 'agreed' => true, 'instead_of_texts' => $insteadOfTexts])->assertSessionHas('success');
    }

    private function book(string $local = '2027-03-03 10:00'): Appointment
    {
        $this->post('/appointments', [
            'patient' => $this->client->ulid, 'type' => 'THERAPY', 'provider' => $this->provider->ulid, 'location' => $this->location->ulid,
            'starts_at' => CarbonImmutable::parse($local, 'America/Denver')->toIso8601String(), 'visit_mode' => 'in_person',
        ])->assertSessionHasNoErrors();

        return Appointment::latest('id')->first();
    }

    private function reason(): string
    {
        return constant_codes('cancellation_reasons')[0];
    }

    public function test_staff_record_the_clients_yes_only_after_the_disclosure_and_can_stop_it(): void
    {
        $this->post("/patients/{$this->client->ulid}/email-consent", ['email' => 'jordan@example.com'])->assertSessionHasErrors('agreed');
        $this->assertNull($this->client->emailableAddress());

        $this->agreeToEmail();
        $this->assertSame('jordan@example.com', $this->client->emailableAddress()->email);
        $consent = $this->client->consents()->where('consent_type', ConsentType::Email)->sole();
        $this->assertTrue($consent->is_granted);
        $this->assertSame('email-staff-2026-12', $consent->disclosure_version);

        $this->delete("/patients/{$this->client->ulid}/email-consent")->assertSessionHas('success');
        $this->assertNull($this->client->emailableAddress());
        $this->assertFalse($this->client->consents()->where('consent_type', ConsentType::Email)->latest('id')->first()->is_granted);
    }

    public function test_a_client_without_texts_is_emailed_the_booking_with_its_calendar_entry(): void
    {
        $this->agreeToEmail();
        $visit = $this->book();

        $email = PatientMessage::sole();
        $this->assertSame([Channel::Email, MessageStatus::Sent, $visit->id], [$email->channel, $email->status, $email->appointment_id]);
        Mail::assertSent(PatientEmail::class, function (PatientEmail $mail) use ($visit) {
            $mail->assertTo('jordan@example.com');
            $mail->assertHasSubject('Calm Mind: Your first appointment');   // a new client's first
            $mail->assertSeeInHtml('Details or changes');
            $calendar = CalendarEntry::for($visit);

            return count($mail->attachments()) === 1 && str_contains($calendar, 'METHOD:PUBLISH') && str_contains($calendar, "UID:{$visit->ulid}@vistora")
                && str_contains($calendar, 'DTSTART:20270303T170000Z') && ! str_contains($calendar, 'Hart');   // the clinic and where, never who it's with
        });
    }

    public function test_a_moved_session_keeps_its_calendar_entry_and_a_cancelled_one_takes_it_out(): void
    {
        $this->agreeToEmail();
        $first = $this->book();
        $this->patch("/appointments/{$first->ulid}/move", ['starts_at' => CarbonImmutable::parse('2027-03-03 11:00', 'America/Denver')->toIso8601String(), 'provider' => $this->provider->ulid]);
        $moved = Appointment::latest('id')->first();

        $this->assertStringContainsString('Your appointment is now Wed, Mar 3 at 11:00 AM', PatientMessage::latest('id')->first()->body);
        $this->assertStringContainsString("UID:{$first->ulid}@vistora", CalendarEntry::for($moved));   // the same entry, moved

        $this->patch("/appointments/{$moved->ulid}/status", ['status' => 'cancelled', 'cancelled_by' => 'clinic', 'cancellation_reason' => $this->reason()])->assertSessionHasNoErrors();
        $cancelled = PatientMessage::latest('id')->first();
        $this->assertStringContainsString("We're sorry, we need to cancel your appointment Wed, Mar 3 at 11:00 AM", $cancelled->body);
        $this->assertTrue($cancelled->must_reach);
        $this->assertStringContainsString('METHOD:CANCEL', CalendarEntry::for($moved->fresh()));
    }

    public function test_a_session_the_client_cancelled_themselves_sends_them_nothing(): void
    {
        $this->agreeToEmail();
        $visit = $this->book();

        $this->patch("/appointments/{$visit->ulid}/status", ['status' => 'cancelled', 'cancelled_by' => 'patient', 'cancellation_reason' => $this->reason()]);

        $this->assertSame(1, PatientMessage::count());   // the booking only
    }

    public function test_texts_still_go_first_unless_the_client_prefers_email(): void
    {
        $this->client->phones()->update(['can_receive_sms' => true]);
        $this->agreeToEmail();
        $this->book('2027-03-03 10:00');
        $this->assertSame(Channel::Sms, PatientMessage::latest('id')->first()->channel);

        $this->agreeToEmail(insteadOfTexts: true);
        $this->book('2027-03-04 10:00');
        $this->assertSame(Channel::Email, PatientMessage::latest('id')->first()->channel);
    }

    public function test_a_reminder_waits_for_the_morning_then_goes_out_by_email(): void
    {
        $this->setOrganizationSettings($this->clinic, ['texts_from' => '10:00']);   // the clinic's messages go out from 10 AM
        $this->agreeToEmail();
        $visit = $this->book('2027-03-03 09:00');   // reminded a day before: 9 AM, before the hours open
        Mail::fake();

        $this->travelTo(CarbonImmutable::parse('2027-03-02 09:05', 'America/Denver'));
        $this->artisan('appointments:send-reminders')->assertSuccessful();
        $waiting = PatientMessage::where('appointment_id', $visit->id)->where('status', MessageStatus::Queued)->sole();
        Mail::assertNothingSent();

        $this->travelTo($waiting->send_after);
        $this->artisan('messages:send-queued')->assertSuccessful();
        $this->assertSame(MessageStatus::Sent, $waiting->fresh()->status);
        Mail::assertSent(PatientEmail::class, fn (PatientEmail $mail) => $mail->hasSubject('Calm Mind: Reminder: Wed, Mar 3 at 9:00 AM'));
    }

    public function test_someone_no_text_or_email_reaches_gets_a_call_for_what_must_reach_them(): void
    {
        $visit = $this->book();
        $this->assertSame(0, PatientMessage::count());   // nothing reaches them

        $this->patch("/appointments/{$visit->ulid}/status", ['status' => 'cancelled', 'cancelled_by' => 'clinic', 'cancellation_reason' => $this->reason()]);

        $this->assertTrue(Task::where('task_type', TaskType::Callback)->where('patient_id', $this->client->id)->exists());   // a person calls
    }

    public function test_forms_go_by_email_to_a_client_who_agreed(): void
    {
        $this->agreeToEmail();
        $template = FormTemplate::create(['name' => 'Intake', 'is_active' => true, 'is_for_new_patients' => false]);
        $template->versions()->create(['version' => 1, 'fields' => [['key' => 'why', 'type' => 'long_text', 'label' => 'What brings you in?', 'required' => true]], 'needs_signature' => false]);

        $this->post("/patients/{$this->client->ulid}/forms", ['forms' => [$template->ulid]])->assertSessionHas('success', 'One form waits for Jordan: sent them the link.');

        Mail::assertSent(PatientEmail::class, fn (PatientEmail $mail) => $mail->hasSubject('Calm Mind: Forms to fill in') && $mail->attachments() === []);
    }
}
