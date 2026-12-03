<?php

use App\Support\Database\Constraint;
use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // When a session's reminder goes out. Who gets it is decided then: everyone still expected at it (a
        // person who joins a couple's sessions later is reminded too), each with their own text and link.
        Schema::create('appointment_reminders', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('appointment_id', 'appointments', 'cascade');
            $table->string('kind', 10)->default('ahead')->comment('ReminderKind: ahead (before the session) | join (a video session\'s join link)');
            $table->timestampTz('scheduled_at');
            $table->string('status', 15)->comment('scheduled | sent | skipped (the session was off by then)');
            $table->auditColumns();

            $table->comment('Reminders a visit gets (ahead of time, join link), and whether each went.');
        });

        // The reminder job only looks at reminders still to send.
        DB::statement("CREATE INDEX appointment_reminders_due ON appointment_reminders (scheduled_at) WHERE status = 'scheduled'");
        Constraint::uniqueWhere('appointment_reminders', 'one_waiting', 'organization_id, appointment_id, kind', "status = 'scheduled'");   // a session is reminded once of each kind
        Constraint::in('appointment_reminders', 'kind', ['ahead', 'join']);
        Constraint::in('appointment_reminders', 'status', ['scheduled', 'sent', 'skipped']);

        RowLevelSecurity::enable('appointment_reminders');
        Stamps::on('appointment_reminders');
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_reminders');
    }
};
