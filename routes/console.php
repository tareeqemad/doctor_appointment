<?php

use App\Actions\Agent\IssuePulseToken;
use App\Actions\Appointments\AnswerOverdueRequests;
use App\Actions\Appointments\EscalateRequests;
use App\Actions\Appointments\SendDueReminders;
use App\Actions\Messages\SendQueuedTexts;
use App\Enums\AppointmentStatus;
use App\Models\ApiIdempotencyKey;
use App\Models\Appointment;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 | Appointment reminders, clinic by clinic (each inside its own tenant, so RLS applies). The list of
 | clinics comes from the platform connection, the one login allowed to see every clinic.
 */
Artisan::command('appointments:send-reminders', function (SendDueReminders $sendDueReminders, TenantContext $tenant) {
    $clinics = DB::connection(config('database.platform') ?: null)->table('organizations')->where('is_active', true)->pluck('id');

    $sent = $clinics->sum(function (int $clinicId) use ($sendDueReminders, $tenant) {
        $tenant->enter($clinicId);

        return $sendDueReminders->handle();
    });

    $this->info("Reminders handled: {$sent}");
})->purpose('Text patients the reminders that are due');

Schedule::command('appointments:send-reminders')->everyFiveMinutes()->withoutOverlapping();

/*
 | Texts the clinic sent on its own outside its texting hours (a request answered by its rules at
 | night): they go out once the texting hours start.
 */
Artisan::command('messages:send-queued', function (SendQueuedTexts $sendQueued, TenantContext $tenant) {
    $clinics = DB::connection(config('database.platform') ?: null)->table('organizations')->where('is_active', true)->pluck('id');

    $sent = $clinics->sum(function (int $clinicId) use ($sendQueued, $tenant) {
        $tenant->enter($clinicId);

        return $sendQueued->handle();
    });

    $this->info("Queued texts handled: {$sent}");
})->purpose('Send the texts that waited for each clinic\'s texting hours');

Schedule::command('messages:send-queued')->everyMinute()->withoutOverlapping();

/*
 | Times Pulse held for a caller who never said yes: free them once the hold runs out, so they show
 | as open again (a held visit blocks its time, like any booked one).
 */
Artisan::command('appointments:expire-holds', function (TenantContext $tenant) {
    $clinics = DB::connection(config('database.platform') ?: null)->table('organizations')->where('is_active', true)->pluck('id');

    $expired = $clinics->sum(function (int $clinicId) use ($tenant) {
        $tenant->enter($clinicId);

        return Appointment::where('status', AppointmentStatus::Pending)->where('hold_expires_at', '<', now())->update(['status' => AppointmentStatus::Expired]);
    });

    $this->info("Holds expired: {$expired}");
})->purpose('Free the times Pulse held that were never confirmed');

Schedule::command('appointments:expire-holds')->everyMinute()->withoutOverlapping();

/*
 | Visit requests no one answered within the clinic's approval window (Settings → Booking): declined
 | or approved, as the clinic chose, so no patient is left not knowing whether their visit is on.
 */
Artisan::command('appointments:answer-overdue-requests', function (AnswerOverdueRequests $answerOverdue, TenantContext $tenant) {
    $clinics = DB::connection(config('database.platform') ?: null)->table('organizations')->where('is_active', true)->pluck('id');

    $answered = $clinics->sum(function (int $clinicId) use ($answerOverdue, $tenant) {
        $tenant->enter($clinicId);

        return $answerOverdue->handle();
    });

    $this->info("Requests answered: {$answered}");
})->purpose('Answer the visit requests no one answered in time, as each clinic chose');

Schedule::command('appointments:answer-overdue-requests')->everyMinute()->withoutOverlapping();

/*
 | Visit requests about to run out of time: raised in the inbox, and the clinic texted (no patient
 | details) when it gave a number for it, so someone answers before the clinic's rule does.
 */
Artisan::command('appointments:escalate-requests', function (EscalateRequests $escalate, TenantContext $tenant) {
    $clinics = DB::connection(config('database.platform') ?: null)->table('organizations')->where('is_active', true)->pluck('id');

    $raised = $clinics->sum(function (int $clinicId) use ($escalate, $tenant) {
        $tenant->enter($clinicId);

        return $escalate->handle();
    });

    $this->info("Requests raised: {$raised}");
})->purpose('Raise the visit requests about to run out of time, and tell the clinic');

Schedule::command('appointments:escalate-requests')->everyFiveMinutes()->withoutOverlapping();

/*
 | Idempotency keys are kept a day (EnforceIdempotency): after that a retry is a new request, and
 | the stored answers (encrypted) are deleted.
 */
Artisan::command('api:prune-idempotency-keys', function (TenantContext $tenant) {
    $clinics = DB::connection(config('database.platform') ?: null)->table('organizations')->pluck('id');

    $pruned = $clinics->sum(function (int $clinicId) use ($tenant) {
        $tenant->enter($clinicId);

        return ApiIdempotencyKey::where('expires_at', '<=', now())->delete();
    });

    $this->info("Idempotency keys pruned: {$pruned}");
})->purpose('Delete idempotency keys (and their stored answers) that have expired');

Schedule::command('api:prune-idempotency-keys')->dailyAt('03:17')->withoutOverlapping();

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
