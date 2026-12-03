<?php

use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Each person a reminder went to, and the message they got (none: no number that takes texts).
        // Whether it reached them is the message's own status.
        Schema::create('appointment_reminder_recipients', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            // the unique index below covers it
            $table->tenantForeignId('appointment_reminder_id', 'appointment_reminders', 'cascade', index: false);
            $table->tenantForeignId('patient_id', 'patients');
            $table->tenantForeignId('patient_message_id', 'patient_messages')->nullable();
            $table->auditColumns();

            $table->unique(['organization_id', 'appointment_reminder_id', 'patient_id'], 'appointment_reminder_recipients_once');

            $table->comment('Who each reminder went to (the patient, or a guardian).');
        });

        RowLevelSecurity::enable('appointment_reminder_recipients');
        Stamps::on('appointment_reminder_recipients');
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_reminder_recipients');
    }
};
