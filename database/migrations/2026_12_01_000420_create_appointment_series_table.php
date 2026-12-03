<?php

use App\Support\Database\Constraint;
use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Appointments, waitlist and follow-ups.
 *
 * Double booking is blocked by the database: an EXCLUDE constraint on blocked_range
 * per provider and concurrency slot (docs/DATABASE.md §6).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Recurring visits (weekly therapy, a course of treatment): the pattern they were booked with.
        // Each visit is still its own appointments row; the series only groups them.
        Schema::create('appointment_series', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->ulid('ulid')->unique();
            $table->tenantForeignId('patient_id', 'patients');
            $table->tenantForeignId('provider_id', 'providers');
            $table->smallInteger('repeat_every_weeks')->comment('1 = weekly, 2 = every other week …');
            $table->smallInteger('planned_visits')->comment('how many were asked for (some dates may have been taken)');
            $table->timestampTz('ended_at')->nullable()->comment('stopped: the later visits were cancelled');
            $table->auditColumns();

            $table->comment('A recurring visit (weekly therapy); each visit is its own appointments row.');
        });

        Constraint::check('appointment_series', 'valid_pattern', 'repeat_every_weeks BETWEEN 1 AND 4 AND planned_visits BETWEEN 2 AND 52');

        RowLevelSecurity::enable('appointment_series');
        Stamps::on('appointment_series');
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_series');
    }
};
