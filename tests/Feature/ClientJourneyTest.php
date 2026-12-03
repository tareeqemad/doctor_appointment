<?php

namespace Tests\Feature;

use App\Actions\Appointments\BookAppointment;
use App\Actions\Clients\QueueClientFollowUps;
use App\Actions\Settings\InstallDefaultConstants;
use App\Enums\AppointmentStatus;
use App\Enums\PatientStatus;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\Organization;
use App\Models\OrganizationSettings;
use App\Models\Patient;
use App\Models\Provider;
use App\Models\Task;
use App\Models\WorkQueue;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Clients → Journey: every client in one stage, read from their visits, and where new clients come from. */
class ClientJourneyTest extends TestCase
{
    use RefreshDatabase;

    private Organization $clinic;

    private Provider $provider;

    private Location $location;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clinic = Organization::factory()->create();
        (new InstallDefaultConstants)->handle($this->clinic);
        $this->signInToClinic($this->clinic);
        $this->provider = Provider::factory()->for($this->clinic)->create();
        $this->location = Location::factory()->for($this->clinic)->create();
    }

    private function client(array $attributes = []): Patient
    {
        return Patient::factory()->for($this->clinic)->create(['status' => 'active', 'created_at' => now()->subDays(3), ...$attributes]);   // the factory's own date is random
    }

    /** A visit $daysFromNow (negative: past); each at its own hour so none overlap. */
    private function visit(Patient $client, int $daysFromNow, AppointmentStatus $status): void
    {
        static $hour = 0;
        $startsAt = now()->addDays($daysFromNow)->startOfDay()->addHours(8 + $hour++ % 10);
        Appointment::factory()->for($this->clinic)->create([
            'patient_id' => $client->id, 'provider_id' => $this->provider->id, 'location_id' => $this->location->id,
            'starts_at' => $startsAt, 'ends_at' => $startsAt->copy()->addHour(), 'status' => $status,
            'completed_at' => $status === AppointmentStatus::Completed ? $startsAt->copy()->addHour() : null,
            'cancelled_at' => $status === AppointmentStatus::Cancelled ? $startsAt->copy()->subDay() : null,
        ]);
    }

    public function test_each_client_is_in_the_stage_their_visits_put_them_in(): void
    {
        $inquiry = $this->client(['first_name' => 'Riley', 'referral_source' => 'psychology_today']);
        $this->client(['created_at' => now()->subDays(120)]);   // an old inquiry that never booked: out of the pipeline
        $booked = $this->client();
        $this->visit($booked, 3, AppointmentStatus::Confirmed);
        $inCare = $this->client();
        $this->visit($inCare, -7, AppointmentStatus::Completed);
        $this->visit($inCare, 7, AppointmentStatus::Confirmed);
        $drifted = $this->client(['first_name' => 'Quinn']);
        $this->visit($drifted, -40, AppointmentStatus::Completed);
        $this->visit($drifted, -10, AppointmentStatus::Cancelled);   // a cancelled visit isn't one ahead
        $this->client(['status' => 'inactive']);

        $this->get('/patients/journey')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('patients/Journey')
            ->where('stage', 'follow_up')
            ->where('stages', fn ($stages) => collect($stages)->pluck('count', 'value')->all() === ['inquiry' => 1, 'booked' => 1, 'in_care' => 1, 'follow_up' => 1, 'ended' => 1])
            ->has('clients.data', 1)
            ->where('clients.data.0.ulid', $drifted->ulid)
            ->where('clients.data.0.last_seen', fn ($ago) => str_contains($ago, 'ago')));

        // new in the last 90 days (the old inquiry isn't): how far each got
        $this->get('/patients/journey')->assertInertia(fn (Assert $page) => $page
            ->where('funnel.steps', fn ($steps) => collect($steps)->pluck('value')->all() === [5, 3, 2, 0]));

        $this->get('/patients/journey?stage=inquiry')->assertInertia(fn (Assert $page) => $page
            ->where('clients.data.0.ulid', $inquiry->ulid)
            ->where('clients.data.0.source', 'Psychology Today'));
    }

    public function test_with_follow_ups_off_no_one_is_due_and_the_seen_stay_in_care(): void
    {
        OrganizationSettings::for($this->clinic->id)->update(['follow_up_after_days' => 0]);
        $client = $this->client();
        $this->visit($client, -60, AppointmentStatus::Completed);

        $this->get('/patients/journey')->assertInertia(fn (Assert $page) => $page
            ->where('followUpDays', 0)
            ->where('stages.3.count', 0)
            ->where('stages.2.count', 1));
    }

    public function test_the_chart_records_how_a_client_found_the_clinic_and_the_journey_counts_it(): void
    {
        $client = $this->client();
        $this->visit($client, -3, AppointmentStatus::Completed);

        $this->patch("/patients/{$client->ulid}/referral", ['referral_source' => 'no_such_source'])->assertSessionHasErrors('referral_source');
        $this->patch("/patients/{$client->ulid}/referral", ['referral_source' => 'another_provider', 'referral_note' => ' Dr. Kim '])->assertSessionHas('success');

        $client->refresh();
        $this->assertSame('another_provider', $client->referral_source);
        $this->assertSame('Dr. Kim', $client->referral_note);
        $this->get("/patients/{$client->ulid}")->assertInertia(fn (Assert $page) => $page->where('patient.referral', 'Another provider')->where('patient.referral_note', 'Dr. Kim'));

        $this->client();   // never asked
        $this->get('/patients/journey')->assertInertia(fn (Assert $page) => $page
            ->where('cameFrom', fn ($sources) => collect($sources)->keyBy('label')->map(fn ($s) => [$s['value'], $s['seen']])->all() === ['Another provider' => [1, 1], 'Not recorded' => [1, 0]]));
    }

    public function test_only_someone_who_edits_charts_changes_where_a_client_came_from(): void
    {
        $client = $this->client();
        $this->signInToClinic($this->clinic, 'billing');

        $this->patch("/patients/{$client->ulid}/referral", ['referral_source' => 'search'])->assertForbidden();
    }

    public function test_reaching_out_puts_the_client_in_the_inbox_once_and_booking_closes_it(): void
    {
        $client = $this->client();
        $client->phones()->update(['can_receive_sms' => true]);
        $this->visit($client, -40, AppointmentStatus::Completed);

        $this->post("/patients/{$client->ulid}/reach-out", ['stage' => 'follow_up'])->assertSessionHas('success');
        $this->post("/patients/{$client->ulid}/reach-out", ['stage' => 'follow_up'])->assertSessionHas('success', "{$client->full_name} is already in the inbox.");

        $task = Task::sole();
        $this->assertSame(TaskType::FollowUpOutreach, $task->task_type);
        $this->assertSame($client->primaryPhone->number, $task->callback_phone);
        $this->get('/inbox?tab=callbacks')->assertInertia(fn (Assert $page) => $page->where('items.data.0.ulid', $task->ulid));
        $this->get('/patients/journey')->assertInertia(fn (Assert $page) => $page->where('clients.data.0.outreach', ['open' => true, 'text' => 'In the inbox']));

        // they book (however they do it): the follow-up is answered
        app(BookAppointment::class)->booked(Appointment::factory()->for($this->clinic)->create(['patient_id' => $client->id, 'provider_id' => $this->provider->id, 'location_id' => $this->location->id, 'starts_at' => now()->addDays(3), 'ends_at' => now()->addDays(3)->addHour()]));
        $this->assertSame(TaskStatus::Done, $task->fresh()->status);
        $this->assertSame('Booked a visit', $task->fresh()->resolution);
    }

    public function test_each_morning_clients_due_a_follow_up_go_to_the_inbox_unless_tried_lately(): void
    {
        $due = $this->client();
        $this->visit($due, -40, AppointmentStatus::Completed);
        $triedLately = $this->client();
        $this->visit($triedLately, -40, AppointmentStatus::Completed);
        Task::factory()->create(['organization_id' => $this->clinic->id, 'work_queue_id' => WorkQueue::frontDesk($this->clinic->id)->id, 'patient_id' => $triedLately->id, 'task_type' => TaskType::FollowUpOutreach, 'title' => 'No session booked since the last one', 'status' => TaskStatus::Done, 'completed_at' => now()->subDays(5)]);

        app(TenantContext::class)->enter($this->clinic->id);
        $this->assertSame(1, app(QueueClientFollowUps::class)->handle());
        $this->assertSame(0, app(QueueClientFollowUps::class)->handle());   // already there
        $this->assertTrue(Task::open()->where('patient_id', $due->id)->exists());

        OrganizationSettings::for($this->clinic->id)->update(['follow_up_to_inbox' => false]);
        Task::open()->update(['status' => TaskStatus::Cancelled, 'updated_by_user_id' => null]);
        $this->assertSame(0, app(QueueClientFollowUps::class)->handle());   // the clinic turned it off
    }

    public function test_care_ends_with_a_reason_once_nothing_is_booked_and_can_resume(): void
    {
        $client = $this->client();
        $this->visit($client, -40, AppointmentStatus::Completed);
        $this->visit($client, 5, AppointmentStatus::Confirmed);

        $this->delete("/patients/{$client->ulid}/care", ['reason' => 'moved'])->assertSessionHasErrors(['cancel_visits' => 'They have 1 visit ahead.']);
        $this->post("/patients/{$client->ulid}/reach-out", ['stage' => 'follow_up'])->assertStatus(409);   // not due a follow-up: a visit is booked
        Task::factory()->create(['organization_id' => $this->clinic->id, 'work_queue_id' => WorkQueue::frontDesk($this->clinic->id)->id, 'patient_id' => $client->id, 'task_type' => TaskType::FollowUpOutreach, 'title' => 'Follow up', 'status' => TaskStatus::Open]);

        $this->delete("/patients/{$client->ulid}/care", ['reason' => 'nope'])->assertSessionHasErrors('reason');
        $this->delete("/patients/{$client->ulid}/care", ['reason' => 'moved', 'cancel_visits' => true])->assertSessionHas('success');

        $this->assertSame(0, Appointment::where('patient_id', $client->id)->ahead()->count());   // their visit ahead, cancelled with it
        $client->refresh();
        $this->assertSame(PatientStatus::Inactive, $client->status);
        $this->assertSame(['moved', now($this->clinic->timezone)->toDateString()], [$client->ended_care_reason, $client->ended_care_on->toDateString()]);   // the clinic's day, not UTC's
        $this->assertSame('Care ended: Moved away', Task::sole()->resolution);   // the follow-up waiting for them closed
        $this->get('/patients/journey?stage=ended')->assertInertia(fn (Assert $page) => $page
            ->where('clients.data.0.why', 'Moved away')
            ->where('whyTheyLeft', [['label' => 'Moved away', 'value' => 1]])
            ->where('stages.3.count', 0));

        $this->post("/patients/{$client->ulid}/care")->assertSessionHas('success');
        $client->refresh();
        $this->assertSame(PatientStatus::Active, $client->status);
        $this->assertNull($client->ended_care_reason);
    }

    public function test_a_provider_sees_only_their_own_clients(): void
    {
        $other = Provider::factory()->for($this->clinic)->create();
        $mine = $this->client(['primary_provider_id' => $this->provider->id]);
        $this->visit($mine, -40, AppointmentStatus::Completed);
        $theirs = $this->client(['primary_provider_id' => $other->id]);
        $this->visit($theirs, -41, AppointmentStatus::Completed);

        $this->get("/patients/journey?provider={$this->provider->ulid}")->assertInertia(fn (Assert $page) => $page
            ->where('provider', $this->provider->ulid)
            ->where('stages.3.count', 1)
            ->where('clients.data.0.ulid', $mine->ulid)
            ->has('clients.data', 1));
        $this->get('/patients/journey')->assertInertia(fn (Assert $page) => $page->where('stages.3.count', 2));
    }

    public function test_care_ended_from_an_inbox_call_closes_that_call_with_why(): void
    {
        $client = $this->client();
        $this->visit($client, -40, AppointmentStatus::Completed);
        $call = Task::factory()->create(['organization_id' => $this->clinic->id, 'work_queue_id' => WorkQueue::frontDesk($this->clinic->id)->id, 'patient_id' => $client->id, 'task_type' => TaskType::Callback, 'title' => 'Wants to talk', 'status' => TaskStatus::Open]);
        $someoneElses = Task::factory()->create(['organization_id' => $this->clinic->id, 'work_queue_id' => WorkQueue::frontDesk($this->clinic->id)->id, 'patient_id' => $this->client()->id, 'task_type' => TaskType::Callback, 'title' => 'Other', 'status' => TaskStatus::Open]);

        $this->postJson("/inbox/tasks/{$call->ulid}")->assertJsonPath('can_end_care', true);
        $crisis = Task::factory()->create(['organization_id' => $this->clinic->id, 'patient_id' => $client->id, 'title' => 'In crisis', 'priority' => TaskPriority::Stat]);
        $this->postJson("/inbox/tasks/{$crisis->ulid}")->assertJsonPath('can_end_care', false);   // a call for help is never answered by ending care
        $this->delete("/patients/{$client->ulid}/care", ['reason' => 'cost', 'task' => $someoneElses->ulid])->assertSessionHas('success');
        $this->assertTrue($someoneElses->fresh()->isOpen());   // only an item of theirs closes

        $client->refresh()->update(['status' => 'active', 'ended_care_on' => null, 'ended_care_reason' => null]);   // back in care, to end it from the call
        $this->delete("/patients/{$client->ulid}/care", ['reason' => 'cost', 'task' => $call->ulid])->assertSessionHas('success');
        $this->assertSame([TaskStatus::Done, 'Care ended: Cost'], [$call->fresh()->status, $call->fresh()->resolution]);
    }

    public function test_people_not_on_file_who_reached_out_are_counted_with_the_inquiries(): void
    {
        $desk = WorkQueue::frontDesk($this->clinic->id)->id;
        foreach ([[TaskType::AgentHandoff, 'normal'], [TaskType::Callback, 'high'], [TaskType::AgentHandoff, 'stat']] as [$type, $priority]) {
            Task::factory()->create(['organization_id' => $this->clinic->id, 'work_queue_id' => $desk, 'patient_id' => null, 'task_type' => $type, 'title' => 'New caller', 'status' => TaskStatus::Open, 'priority' => $priority]);
        }

        $this->get('/patients/journey?stage=inquiry')->assertInertia(fn (Assert $page) => $page->where('notOnFile', 2));   // a crisis is not an inquiry
    }

    public function test_ending_care_cancels_visits_as_the_clinic_never_as_a_late_cancel_and_a_client_has_one_open_follow_up(): void
    {
        OrganizationSettings::for($this->clinic->id)->update(['late_cancel_hours' => 48, 'late_cancel_policy' => 'Full fee']);
        $client = $this->client();
        $this->visit($client, -40, AppointmentStatus::Completed);
        $this->visit($client, 1, AppointmentStatus::Confirmed);   // inside the late window

        $this->delete("/patients/{$client->ulid}/care", ['reason' => 'referred_out', 'cancel_visits' => true])->assertSessionHas('success');
        $cancelled = Appointment::where('patient_id', $client->id)->where('status', AppointmentStatus::Cancelled)->sole();
        $this->assertFalse($cancelled->is_late_cancellation);
        $this->assertSame('clinic', $cancelled->cancelled_by_party->value);

        $other = $this->client();
        $this->visit($other, -40, AppointmentStatus::Completed);
        $desk = WorkQueue::frontDesk($this->clinic->id)->id;
        Task::factory()->create(['organization_id' => $this->clinic->id, 'work_queue_id' => $desk, 'patient_id' => $other->id, 'task_type' => TaskType::FollowUpOutreach, 'title' => 'Follow up', 'status' => TaskStatus::Open]);
        $this->expectException(UniqueConstraintViolationException::class);   // the database keeps it to one
        Task::factory()->create(['organization_id' => $this->clinic->id, 'work_queue_id' => $desk, 'patient_id' => $other->id, 'task_type' => TaskType::FollowUpOutreach, 'title' => 'Again', 'status' => TaskStatus::Open]);
    }
}
