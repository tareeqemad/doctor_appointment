<?php

namespace Tests\Feature;

use App\Actions\Appointments\ChangeAppointmentStatus;
use App\Actions\Messages\ChangeTextConsent;
use App\Actions\Patients\MergePatients;
use App\Enums\AppointmentStatus;
use App\Enums\AuditAction;
use App\Enums\Channel;
use App\Enums\Direction;
use App\Enums\MessageAuthor;
use App\Enums\MessageStatus;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\OrganizationSettings;
use App\Models\Patient;
use App\Models\PatientMessage;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** One patient's chart: how to reach them, their visits and texts, and the charts merged into it. */
class PatientChartTest extends TestCase
{
    use RefreshDatabase;

    private Organization $clinic;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clinic = Organization::factory()->create();
        $this->signInToClinic($this->clinic);
    }

    public function test_a_chart_shows_who_they_are_how_to_reach_them_and_is_audited(): void
    {
        $patient = Patient::factory()->for($this->clinic)->create(['first_name' => 'Jordan', 'last_name' => 'Lee']);
        $phone = $patient->phones()->sole();
        $text = PatientMessage::create(['organization_id' => $this->clinic->id, 'patient_id' => $patient->id, 'direction' => Direction::Inbound, 'channel' => Channel::Sms, 'author_type' => MessageAuthor::Patient, 'body' => 'STOP', 'status' => MessageStatus::Received]);
        app(ChangeTextConsent::class)->handle($patient->phones()->with('patient')->get(), $text, false);

        $this->get("/patients/{$patient->ulid}")->assertInertia(fn (Assert $page) => $page
            ->component('patients/Show')
            ->where('patient.name', 'Jordan Lee')
            ->where('phones.0.number', $phone->formatted)
            ->where('phones.0.texts', 'Texted STOP')
            ->where('texts.0.body', 'STOP')
            ->where('consents.0.what', 'Texts')
            ->where('consents.0.granted', false)
            ->where('consents.0.how', 'by text'));

        $this->assertSame(1, AuditLog::where('action', AuditAction::View)->where('subject_id', $patient->id)->count());
    }

    public function test_a_merged_charts_address_leads_to_the_chart_it_joined(): void
    {
        $kept = Patient::factory()->for($this->clinic)->create();
        $duplicate = Patient::factory()->for($this->clinic)->create();
        app(MergePatients::class)->handle($kept, $duplicate);

        $this->get("/patients/{$duplicate->ulid}")->assertRedirect("/patients/{$kept->ulid}");
        $this->get("/patients/{$kept->ulid}")->assertInertia(fn (Assert $page) => $page->where('mergedFrom.0.mrn', $duplicate->mrn));
    }

    public function test_a_late_cancellation_is_stamped_when_it_happens_and_a_move_is_not_one(): void
    {
        app(TenantContext::class)->enter($this->clinic->id);   // the actions run here, outside a request
        OrganizationSettings::for($this->clinic->id)->update(['late_cancel_hours' => 24, 'late_cancel_policy' => '$75 fee']);
        $patient = Patient::factory()->for($this->clinic)->create();
        $visit = fn (string $when) => Appointment::factory()->for($this->clinic)->create(['patient_id' => $patient->id, 'starts_at' => now()->add($when), 'ends_at' => now()->add($when)->addHour()]);
        $changeStatus = app(ChangeAppointmentStatus::class);

        $late = $changeStatus->handle($visit('3 hours'), AppointmentStatus::Cancelled, 'sick');
        $moved = $changeStatus->handle($visit('5 hours'), AppointmentStatus::Cancelled, 'patient_request', isMove: true);
        $early = $changeStatus->handle($visit('3 days'), AppointmentStatus::Cancelled, 'sick');

        $this->assertTrue($late->is_late_cancellation);
        $this->assertFalse($moved->is_late_cancellation);
        $this->assertFalse($early->is_late_cancellation);

        // the clinic changes its window later: what happened stays as it was
        OrganizationSettings::for($this->clinic->id)->update(['late_cancel_hours' => 0, 'late_cancel_policy' => null]);
        $this->get("/patients/{$patient->ulid}")->assertInertia(fn (Assert $page) => $page->where('glance.late_cancels', 1));
    }

    public function test_a_client_with_nothing_booked_weeks_after_their_last_session_is_due_a_follow_up(): void
    {
        $patient = Patient::factory()->for($this->clinic)->create(['status' => 'active']);
        Appointment::factory()->for($this->clinic)->create(['patient_id' => $patient->id, 'status' => AppointmentStatus::Completed, 'starts_at' => now()->subDays(30), 'ends_at' => now()->subDays(30)->addHour(), 'completed_at' => now()->subDays(30)->addHour()]);

        $this->get("/patients/{$patient->ulid}")->assertInertia(fn (Assert $page) => $page
            ->where('glance.completed', 1)
            ->has('upcoming', 0)
            ->where('glance.follow_up', fn ($note) => str_starts_with($note, 'Nothing booked since the last visit')));
        $this->assertSame([$patient->id], Patient::where('organization_id', $this->clinic->id)->dueFollowUp(21)->pluck('id')->all());

        // booked again: no longer due
        Appointment::factory()->for($this->clinic)->create(['patient_id' => $patient->id, 'starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addHour()]);
        $this->get("/patients/{$patient->ulid}")->assertInertia(fn (Assert $page) => $page->where('glance.follow_up', null)->has('upcoming', 1)
            ->where('upcoming.0.calendar', fn (string $url) => str_contains($url, 'location='.Appointment::latest('id')->first()->location->ulid)));   // the calendar shows one location at a time
        $this->assertSame(0, Patient::where('organization_id', $this->clinic->id)->dueFollowUp(21)->count());
    }
}
