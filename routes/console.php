<?php

use App\Actions\Appointments\SendDueReminders;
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
