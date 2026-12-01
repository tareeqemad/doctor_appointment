<?php

namespace Tests\Feature;

use App\Enums\ClinicChore;
use App\Jobs\RunClinicChore;
use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Scheduled work runs as one job per clinic: side by side, and one clinic's trouble stays its own. */
class ClinicChoresTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_clinic_gets_its_own_job_and_a_suspended_one_only_its_cleanup(): void
    {
        Queue::fake();
        [$open, $other] = Organization::factory()->count(2)->create();
        $suspended = Organization::factory()->create(['is_active' => false]);

        $this->artisan('appointments:send-reminders')->expectsOutput('Queued for 2 clinics.')->assertSuccessful();
        $this->artisan('api:prune-idempotency-keys')->expectsOutput('Queued for 3 clinics.')->assertSuccessful();

        $reminders = fn (RunClinicChore $job) => $job->chore === ClinicChore::SendReminders;
        Queue::assertPushed(RunClinicChore::class, fn (RunClinicChore $job) => $reminders($job) && $job->organizationId === $open->id);
        Queue::assertPushed(RunClinicChore::class, fn (RunClinicChore $job) => $reminders($job) && $job->organizationId === $other->id);
        Queue::assertNotPushed(RunClinicChore::class, fn (RunClinicChore $job) => $reminders($job) && $job->organizationId === $suspended->id);
        Queue::assertPushed(RunClinicChore::class, fn (RunClinicChore $job) => $job->chore === ClinicChore::PruneIdempotencyKeys && $job->organizationId === $suspended->id);
    }
}
