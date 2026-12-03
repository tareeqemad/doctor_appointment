<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\BlockType;
use App\Enums\ConfirmationMethod;
use App\Enums\ReminderStatus;
use App\Models\Appointment;
use App\Models\AppointmentReminder;
use App\Models\AppointmentType;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientMessage;
use App\Models\Provider;
use App\Models\ScheduleTemplate;
use App\Models\ScheduleTemplateBlock;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Texts about a visit (booked, reminder) and the private link in them to confirm or cancel. */
class VisitTextsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $clinic;

    private Location $location;

    private Provider $provider;

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2027-03-01 06:00', 'UTC'));

        $this->clinic = Organization::factory()->create(['name' => 'Calm Mind']);
        $this->signInToClinic($this->clinic);
        $this->location = Location::factory()->for($this->clinic)->create(['timezone' => 'America/Denver', 'name' => 'Salt Lake office']);
        $this->provider = Provider::factory()->for($this->clinic)->create(['first_name' => 'Dana', 'last_name' => 'Hart']);
        $this->provider->locations()->attach($this->location->id, ['organization_id' => $this->clinic->id]);
        $type = AppointmentType::factory()->for($this->clinic)->create(['code' => 'THERAPY', 'default_duration_minutes' => 50]);
        $type->providers()->attach($this->provider->id, ['organization_id' => $this->clinic->id]);
        $week = ScheduleTemplate::factory()->create(['organization_id' => $this->clinic->id, 'provider_id' => $this->provider->id, 'location_id' => $this->location->id, 'starts_on' => '2027-02-28']);
        foreach (range(1, 5) as $day) {
            $week->blocks()->create(['organization_id' => $this->clinic->id, 'day_of_week' => $day, 'start_time' => '09:00', 'end_time' => '17:00', 'block_type' => BlockType::Open]);
        }

        $this->patient = Patient::factory()->for($this->clinic)->create(['first_name' => 'Jordan']);
        $this->patient->phones()->update(['can_receive_sms' => true]); // the factory's primary phone
    }

    private function book(string $local = '2027-03-03 10:00'): Appointment
    {
        $this->post('/appointments', [
            'patient' => $this->patient->ulid, 'type' => 'THERAPY', 'provider' => $this->provider->ulid, 'location' => $this->location->ulid,
            'starts_at' => CarbonImmutable::parse($local, 'America/Denver')->toIso8601String(), 'visit_mode' => 'in_person',
        ])->assertSessionHasNoErrors();

        return Appointment::latest('id')->first();
    }

    private function linkIn(PatientMessage $message): string
    {
        preg_match('#/v/([A-Za-z0-9]{40})#', $message->body, $match);

        return "/v/{$match[1]}";
    }

    public function test_booking_texts_the_patient_and_schedules_a_reminder(): void
    {
        $visit = $this->book();

        $text = PatientMessage::sole();
        $this->assertStringStartsWith('Calm Mind: You have your first appointment Wed, Mar 3 at 10:00 AM. Your link has what to expect. Details or changes: http', $text->body);
        $this->assertSame('sent', $text->status->value);

        $reminder = AppointmentReminder::sole();
        $this->assertSame($visit->id, $reminder->appointment_id);
        $this->assertTrue($reminder->scheduled_at->equalTo($visit->starts_at->subDay()));
    }

    public function test_a_reminder_that_would_come_at_night_comes_the_evening_before(): void
    {
        $this->setOrganizationSettings($this->clinic, ['reminder_hours' => 2]);   // the clinic is in New York; the visit's location in Denver: Denver's night counts

        $visit = $this->book('2027-03-03 09:00');   // 2 hours before is 7 AM, before the clinic's texting hours (8 AM to 9 PM)

        $this->assertTrue(AppointmentReminder::sole()->scheduled_at->equalTo(CarbonImmutable::parse('2027-03-02 21:00', 'America/Denver')));
        $this->assertTrue($visit->starts_at->isAfter(AppointmentReminder::sole()->scheduled_at));
    }

    public function test_while_the_clinics_texting_is_off_staff_are_told_to_let_them_know_themselves(): void
    {
        $visit = $this->book();
        config(['services.sms.driver' => 'clinic']);   // no Twilio account connected yet

        $this->patch("/appointments/{$visit->ulid}/move", ['starts_at' => CarbonImmutable::parse('2027-03-03 11:00', 'America/Denver')->toIso8601String(), 'provider' => $this->provider->ulid])
            ->assertSessionHas('success', "Moved to Wed, Mar 3 at 11:00 AM. The clinic's texting isn't on yet: let them know yourself.");
    }

    public function test_the_front_desk_moves_a_visit_and_the_patient_gets_the_new_time(): void
    {
        $visit = $this->book();

        $this->patch("/appointments/{$visit->ulid}/move", ['starts_at' => CarbonImmutable::parse('2027-03-03 11:00', 'America/Denver')->toIso8601String(), 'provider' => $this->provider->ulid])
            ->assertSessionHas('success', 'Moved to Wed, Mar 3 at 11:00 AM. They get a text with the new time.');

        $moved = Appointment::latest('id')->first();
        $this->assertSame(AppointmentStatus::Cancelled, $visit->fresh()->status);
        $this->assertSame($visit->id, $moved->rescheduled_from_appointment_id);
        $this->assertSame(AppointmentStatus::Confirmed, $moved->status);
        $this->assertStringContainsString('Your appointment is now Wed, Mar 3 at 11:00 AM', PatientMessage::latest('id')->first()->body);   // the new time
        $this->patch("/appointments/{$visit->ulid}/move", ['starts_at' => CarbonImmutable::parse('2027-03-03 13:00', 'America/Denver')->toIso8601String(), 'provider' => $this->provider->ulid])->assertStatus(409);
    }

    public function test_a_patient_moves_their_visit_from_its_link_when_the_clinic_books_it_online(): void
    {
        $visit = $this->book();
        $link = $this->linkIn(PatientMessage::sole());
        $this->get($link)->assertInertia(fn (Assert $page) => $page->where('visit.can_move', false));   // not a type booked online
        $this->post("{$link}/slots", ['date' => '2027-03-04'])->assertStatus(409);

        $visit->appointmentType->update(['can_patient_book' => true]);
        ScheduleTemplateBlock::query()->update(['can_patient_book' => true]);
        $this->get($link)->assertInertia(fn (Assert $page) => $page->where('visit.can_move', true));
        $times = $this->post("{$link}/slots", ['date' => '2027-03-04'])->assertOk()->json();
        $this->assertSame('9:00 AM', $times[0]['time']);

        $this->post("{$link}/move", ['starts_at' => $times[0]['starts_at']])->assertSessionHas('success', 'Moved. See you then!');

        $moved = Appointment::latest('id')->first();
        $this->assertSame(AppointmentStatus::Cancelled, $visit->fresh()->status);
        $this->assertSame(AppointmentStatus::Confirmed, $moved->status);   // same provider and visit: it keeps its approval
        $this->assertTrue($moved->starts_at->equalTo(CarbonImmutable::parse('2027-03-04 09:00', 'America/Denver')));
    }

    public function test_a_patient_who_did_not_allow_texts_gets_none(): void
    {
        $this->patient->phones()->update(['can_receive_sms' => false]);
        $this->book();
        $this->assertSame(0, PatientMessage::count());

        $this->travelTo(CarbonImmutable::parse('2027-03-02 17:30', 'UTC'));
        $this->artisan('appointments:send-reminders')->assertSuccessful();
        $this->assertSame(ReminderStatus::Sent, AppointmentReminder::sole()->status);
        $this->assertNull(AppointmentReminder::sole()->recipients()->sole()->patient_message_id);   // reminded, but no text could go
        $this->assertSame(0, PatientMessage::count());
    }

    public function test_due_reminders_go_out_and_a_cancelled_visit_is_skipped(): void
    {
        $kept = $this->book('2027-03-03 10:00');
        $cancelled = $this->book('2027-03-03 14:00');
        $cancelled->update(['status' => AppointmentStatus::Cancelled, 'cancelled_at' => now(), 'cancelled_by_party' => 'patient', 'cancellation_reason' => 'other']);

        $this->travelTo(CarbonImmutable::parse('2027-03-02 22:00', 'UTC')); // both reminders due
        $this->artisan('appointments:send-reminders')->assertSuccessful();   // each clinic on its own job

        $this->assertSame(ReminderStatus::Sent, $kept->reminders()->sole()->status);
        $this->assertStringContainsString('A reminder of your appointment Wed, Mar 3 at 10:00 AM', $kept->reminders()->sole()->recipients()->sole()->message->body);
        $this->assertSame(ReminderStatus::Skipped, $cancelled->reminders()->sole()->status);
    }

    public function test_the_link_shows_the_visit_and_confirms_it(): void
    {
        $visit = $this->book();
        $link = $this->linkIn(PatientMessage::sole());
        auth()->logout();

        $this->get($link)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('visit/Show')
            ->where('clinic', 'Calm Mind')
            ->where('visit.first_name', 'Jordan')
            ->where('visit.when', 'Wednesday, March 3 at 10:00 AM')
            ->where('visit.details_locked', true));   // discreet: where, after their date of birth
        $this->post("{$link}/unlock", ['date_of_birth' => $this->patient->date_of_birth->toDateString()]);
        $this->get($link)->assertInertia(fn (Assert $page) => $page->where('visit.where', 'Salt Lake office'));

        $this->post("{$link}/confirm")->assertSessionHas('success');
        $this->assertSame(ConfirmationMethod::Link, $visit->fresh()->confirmation_method);
    }

    public function test_the_link_cancels_and_then_expires_with_the_visit(): void
    {
        $visit = $this->book();
        $link = $this->linkIn(PatientMessage::sole());
        auth()->logout();

        $this->post("{$link}/cancel")->assertSessionHas('success');
        $this->assertSame(AppointmentStatus::Cancelled, $visit->fresh()->status);

        $this->travelTo(CarbonImmutable::parse('2027-03-04 00:00', 'UTC'));
        $this->get($link)->assertNotFound();
        $this->get('/v/'.str_repeat('x', 40))->assertNotFound();
    }

    public function test_a_client_in_another_state_reads_their_own_time_and_is_texted_in_their_hours(): void
    {
        $this->patient->addresses()->create(['organization_id' => $this->clinic->id, 'address_type' => 'home', 'state' => 'CA', 'is_primary' => true]);
        $this->setOrganizationSettings($this->clinic, ['texts_from' => '09:00']);

        $visit = $this->book('2027-03-03 10:00');   // 10 AM in Utah

        $this->assertStringContainsString('Wed, Mar 3 at 9:00 AM PST', PatientMessage::sole()->body);   // their time, the zone named
        // the reminder a day before: 10 AM Utah is 9 AM in California, the first moment of the clinic's hours there
        $this->assertTrue($visit->reminders()->sole()->scheduled_at->equalTo(CarbonImmutable::parse('2027-03-02 09:00', 'America/Los_Angeles')));
    }

    public function test_a_client_with_no_address_reads_the_clinics_time_unlabelled(): void
    {
        $this->book('2027-03-03 10:00');

        $this->assertStringContainsString('Wed, Mar 3 at 10:00 AM. Your link', PatientMessage::sole()->body);
    }
}
