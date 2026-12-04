<?php

use App\Support\Database\Constraint;
use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Append-only: every decision is a new row; the latest row per consent_type is the patient's current choice.
        Schema::create('patient_consents', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            // covered by (organization_id, patient_id, consent_type, decided_at)
            $table->tenantForeignId('patient_id', 'patients', index: false);
            $table->string('consent_type', 30)->comment('sms | email | voice_calls | call_recording | ai_communication | privacy_notice');
            $table->string('purpose', 20)->nullable()->comment('appointment | care | billing | marketing');
            $table->boolean('is_granted')->comment('false = the patient said no or withdrew');
            $table->string('disclosure_version', 20)->nullable()->comment('the wording they agreed to (required when granted)');
            $table->string('source', 20)->comment('staff | agent | patient_link | sms_reply | import | portal');
            $table->timestampTz('decided_at');
            $table->unsignedBigInteger('evidence_patient_message_id')->nullable()->comment('FK added once patient_messages exists');
            $table->auditColumns();

            $table->index(['organization_id', 'patient_id', 'consent_type', 'decided_at']);
            $table->index(['organization_id', 'evidence_patient_message_id']);

            $table->comment('What a patient agreed to or refused (texts, email...). Never edited: the latest row per kind counts.');
        });
        Constraint::in('patient_consents', 'consent_type', ['sms', 'email', 'voice_calls', 'call_recording', 'ai_communication', 'privacy_notice']);
        Constraint::in('patient_consents', 'purpose', ['appointment', 'care', 'billing', 'marketing']);
        Constraint::in('patient_consents', 'source', ['staff', 'agent', 'patient_link', 'sms_reply', 'import', 'portal']);
        Constraint::check('patient_consents', 'granted_has_disclosure', 'NOT is_granted OR disclosure_version IS NOT NULL');

        RowLevelSecurity::enable('patient_consents');
        RowLevelSecurity::appendOnly('patient_consents');   // history: rows are added, never changed
        Stamps::on('patient_consents');
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_consents');
    }
};
