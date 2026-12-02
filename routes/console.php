<?php

use App\Actions\Agent\IssuePulseToken;
use App\Enums\ClinicChore;
use App\Jobs\RecordQueueHeartbeat;
use App\Jobs\RunClinicChore;
use App\Support\Platform\SystemHealth;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 | Work every clinic needs on a schedule (ClinicChore): each run queues one job per clinic
 | (RunClinicChore), so clinics run side by side and one clinic's failure never holds up the others.
 | The list of clinics comes from the platform connection, the one login allowed to see every clinic.
 | Needs a queue worker (php artisan queue:work) besides the scheduler.
 */
foreach (ClinicChore::cases() as $chore) {
    Artisan::command($chore->command(), function () use ($chore) {
        $clinics = DB::connection(config('database.platform') ?: null)->table('organizations')
            ->when($chore->onlyActiveClinics(), fn ($q) => $q->where('is_active', true))
            ->pluck('id');

        $clinics->each(fn (int $clinicId) => RunClinicChore::dispatch($chore, $clinicId));
        $this->info("Queued for {$clinics->count()} ".str('clinic')->plural($clinics->count()).'.');
    })->purpose($chore->purpose());

    $chore->schedule(Schedule::command($chore->command())->withoutOverlapping());
}

/*
 | The system's heartbeat, every minute: the scheduler says it ran, and queues a job that says a worker
 | ran it. The platform console (System health) reads both: a stale one is a part that stopped.
 */
Schedule::call(function () {
    Cache::forever(SystemHealth::SCHEDULER_RAN_AT, now()->toIso8601String());
    RecordQueueHeartbeat::dispatch();
})->everyMinute()->name('heartbeat');

/*
 | A token for Pulse to call the API as one clinic. Shown once; only its hash is kept.
 */
Artisan::command('pulse:token {clinic : the clinic ulid} {--name=Pulse}', function (TenantContext $tenant, IssuePulseToken $issue) {
    $clinicId = DB::connection(config('database.platform') ?: null)->table('organizations')->where('ulid', $this->argument('clinic'))->value('id');
    if ($clinicId === null) {
        $this->error('No clinic with that ulid.');

        return 1;
    }

    $tenant->enter($clinicId);
    $token = $issue->handle($this->option('name'))['token'];

    $this->info('Pulse API token (shown once, keep it in the Pulse service\'s secrets):');
    $this->line($token);
})->purpose('Issue an API token for Pulse for one clinic');
