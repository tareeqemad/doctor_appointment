<?php

namespace Tests\Feature;

use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\AgentConversation;
use App\Models\Appointment;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private Organization $clinic;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clinic = Organization::factory()->create(['timezone' => 'America/New_York']);
        $this->signInToClinic($this->clinic);
    }

    public function test_root_redirects_to_dashboard(): void
    {
        $this->get('/')->assertRedirect('/dashboard');
    }

    public function test_the_menu_lists_only_modules_that_exist(): void
    {
        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('Patients')
            ->assertDontSee('Claims');
    }

    public function test_todays_numbers_and_schedule_come_from_the_clinics_appointments(): void
    {
        $today = Carbon::now('America/New_York')->startOfDay();
        $at = fn (int $daysAgo, int $hour) => $today->copy()->subDays($daysAgo)->setTime($hour, 0)->utc();

        $this->book($at(0, 1), AppointmentStatus::Confirmed);
        $this->book($at(0, 2), AppointmentStatus::CheckedIn, ['checked_in_at' => now(), 'booked_by_type' => Actor::Agent,
            'agent_conversation_id' => AgentConversation::factory()->create(['organization_id' => $this->clinic->id])->id]);
        $this->book($at(0, 3), AppointmentStatus::Cancelled, ['cancelled_at' => now()]);
        $this->book($at(3, 9), AppointmentStatus::Completed, ['completed_at' => now()]);
        $this->book($at(3, 10), AppointmentStatus::NoShow);

        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('kpis.0.value', 2)            // cancelled visits don't count
            ->where('kpis.1.value', 1)            // checked in
            ->where('kpis.3.value', '50%')        // 1 no-show of 2 past visits
            ->has('schedule', 3)
            ->where('schedule.1.by_pulse', true)
            ->where('schedule.1.status.label', 'Checked in'));
    }

    public function test_needs_you_and_the_inbox_badge_count_the_same_open_work_crisis_first(): void
    {
        Task::factory()->for($this->clinic)->create(['priority' => TaskPriority::Stat]);
        Task::factory()->for($this->clinic)->count(2)->create();
        Task::factory()->for($this->clinic)->create(['task_type' => TaskType::BookingApproval]);
        Task::factory()->for($this->clinic)->create(['status' => TaskStatus::Done, 'completed_at' => now()]);

        $this->get('/dashboard')
            ->assertSee('data-nav-count="inbox"', false)
            ->assertSee('nav-count is-urgent', false)
            ->assertInertia(fn (Assert $page) => $page
                ->where('needs.0.key', 'urgent')
                ->where('needs.0.count', 1)
                ->where('needs.1.count', 2)
                ->where('needs.2.key', 'approvals')
                ->has('needs', 3)              // no notes owed: an admin who isn't a provider
                ->where('waiting.inbox.count', 4)
                ->where('waiting.inbox.urgent', true));
    }

    public function test_nothing_waiting_reads_as_caught_up(): void
    {
        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page->has('needs', 0)->where('waiting.inbox.count', 0));
    }

    /** @param  array<string, mixed>  $attributes */
    private function book(Carbon $startsAt, AppointmentStatus $status, array $attributes = []): void
    {
        Appointment::factory()->create([
            'organization_id' => $this->clinic->id,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addMinutes(30),
            'status' => $status,
            ...$attributes,
        ]);
    }

    public function test_an_admin_gets_a_welcome_whose_steps_tick_themselves_off(): void
    {
        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page
            ->has('welcome.steps', 3)
            ->where('welcome.steps.1.key', 'client')
            ->where('welcome.steps.1.done', false));

        Patient::factory()->create(['organization_id' => $this->clinic->id]);

        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('welcome.steps.1.done', true));
    }

    public function test_staff_who_cannot_change_settings_get_no_welcome(): void
    {
        $this->signInToClinic($this->clinic, 'front_desk');

        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('welcome', null));
    }
}
