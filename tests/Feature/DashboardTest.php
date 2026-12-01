<?php

namespace Tests\Feature;

use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Models\AgentConversation;
use App\Models\Appointment;
use App\Models\Organization;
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
}
