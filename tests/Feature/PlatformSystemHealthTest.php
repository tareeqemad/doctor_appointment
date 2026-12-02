<?php

namespace Tests\Feature;

use App\Enums\PlatformRole;
use App\Jobs\RecordQueueHeartbeat;
use App\Models\Organization;
use App\Models\PlatformStaff;
use App\Models\User;
use App\Support\Platform\SystemHealth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** The platform console → System health: the background parts, and what failed, by name only. */
class PlatformSystemHealthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $owner = User::factory()->create();
        PlatformStaff::create(['user_id' => $owner->id, 'role' => PlatformRole::Owner]);
        $this->actingAs($owner);
    }

    private function failedJob(string $message): string
    {
        $uuid = (string) Str::uuid();
        DB::table('failed_jobs')->insert([
            'uuid' => $uuid, 'connection' => 'database', 'queue' => 'default', 'failed_at' => now(),
            'payload' => json_encode(['uuid' => $uuid, 'displayName' => 'App\\Jobs\\RunCalendarImport', 'job' => 'Illuminate\\Queue\\CallQueuedHandler@call', 'data' => ['commandName' => RecordQueueHeartbeat::class, 'command' => serialize(new RecordQueueHeartbeat)]]),
            'exception' => "Illuminate\\Database\\QueryException: {$message}\n#0 trace",
        ]);

        return $uuid;
    }

    public function test_a_part_that_stopped_beating_is_not_working(): void
    {
        Cache::forever(SystemHealth::SCHEDULER_RAN_AT, now()->subSeconds(30)->toIso8601String());
        Cache::forever(SystemHealth::WORKER_RAN_AT, now()->subMinutes(20)->toIso8601String());   // the worker stopped

        $this->get('/platform/system')->assertInertia(fn (Assert $page) => $page
            ->component('platform/System')
            ->where('state.value', 'down')
            ->where('checks.0.name', 'Scheduler')->where('checks.0.state.value', 'ok')
            ->where('checks.1.name', 'Queue worker')->where('checks.1.state.value', 'down')->where('checks.1.detail', 'Last ran 20 minutes ago'));
    }

    public function test_the_heartbeat_marks_the_scheduler_then_the_worker(): void
    {
        Queue::fake();
        $this->artisan('schedule:run')->assertSuccessful();

        $this->assertNotNull(Cache::get(SystemHealth::SCHEDULER_RAN_AT));
        Queue::assertPushed(RecordQueueHeartbeat::class);
        (new RecordQueueHeartbeat)->handle();
        $this->assertNotNull(Cache::get(SystemHealth::WORKER_RAN_AT));
    }

    public function test_a_failed_job_shows_by_name_never_its_message_and_can_be_retried_or_removed(): void
    {
        $retried = $this->failedJob('insert into patients (first_name) values (Jordan Reyes)');
        $removed = $this->failedJob('another');

        $response = $this->get('/platform/system')->assertInertia(fn (Assert $page) => $page
            ->where('failed_jobs.0.job', 'RunCalendarImport')->where('failed_jobs.0.error', 'QueryException')
            ->where('checks.3.detail', '2 in the last 24 hours'));
        $this->assertStringNotContainsString('Jordan', $response->getContent());   // an error's message can quote a patient

        Queue::fake();
        $this->post("/platform/system/failed-jobs/{$retried}/retry")->assertSessionHas('success');
        $this->delete("/platform/system/failed-jobs/{$removed}")->assertSessionHas('success');
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->post('/platform/system/failed-jobs/'.Str::uuid().'/retry')->assertNotFound();
    }

    public function test_only_platform_staff_see_it(): void
    {
        $this->signInToClinic(Organization::factory()->create());

        $this->get('/platform/system')->assertForbidden();
    }
}
