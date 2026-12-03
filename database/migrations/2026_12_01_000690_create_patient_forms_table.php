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
        // A form sent to one person (alone, or one of a couple's or family's people), what they answered and
        // signed. Completed, it is sealed: content_hash covers the questions, answers and signature, so the
        // clinic can show it was never changed (ESIGN: who signed, when, from where, and to what).
        Schema::create('patient_forms', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->ulid('ulid')->unique();
            // covered by (organization_id, patient_id, status)
            $table->tenantForeignId('patient_id', 'patients', index: false);
            $table->tenantForeignId('appointment_id', 'appointments')->nullable()->comment('the session it was sent before, if any');
            $table->unsignedBigInteger('form_template_id');
            $table->unsignedBigInteger('form_template_version_id');
            $table->string('status', 15)->comment('PatientFormStatus: sent | started | completed | withdrawn');
            $table->text('answers')->nullable()->comment('encrypted JSON: field key → answer');
            $table->text('signed_name')->nullable()->comment('encrypted: the name they typed to sign');
            $table->string('signed_as', 10)->nullable()->comment('a client under 18\'s form: signed by the client or their guardian');
            $table->text('signature')->nullable()->comment('encrypted: the signature they drew (an SVG path)');
            $table->timestampTz('completed_at')->nullable();
            $table->string('completed_from_ip', 45)->nullable();
            $table->string('completed_user_agent', 255)->nullable();
            $table->char('content_hash', 64)->nullable()->comment('sha256 of what was asked, answered and signed, and when');
            $table->auditColumns();

            $table->foreign(['organization_id', 'form_template_version_id', 'form_template_id'], 'patient_forms_version_agrees')
                ->references(['organization_id', 'id', 'form_template_id'])->on('form_template_versions')->restrictOnDelete();
            $table->index(['organization_id', 'patient_id', 'status']);

            $table->comment('A form sent to a patient, its answers and signature.');
        });

        Schema::table('patient_forms', function (Blueprint $blueprint) {
            $blueprint->foreign(['organization_id', 'appointment_id', 'patient_id'], 'patient_forms_appointment_id_agrees')
                ->references(['organization_id', 'appointment_id', 'patient_id'])->on('appointment_attendees')
                ->deferrable()->initiallyImmediate();   // a merge (MergePatients) moves both and drops a person counted twice, checked at commit (no action, not restrict)
        });
        Constraint::in('patient_forms', 'status', ['sent', 'started', 'completed', 'withdrawn']);
        // a form waits once per person: sent again, it's the same one
        Constraint::uniqueWhere('patient_forms', 'one_open_per_form', 'organization_id, patient_id, form_template_id', "status IN ('sent', 'started')");
        Constraint::check('patient_forms', 'sealed_when_completed', "(status = 'completed') = (completed_at IS NOT NULL AND content_hash IS NOT NULL AND answers IS NOT NULL)");
        Constraint::check('patient_forms', 'signed_with_both', '(signed_name IS NULL) = (signature IS NULL)');
        Constraint::check('patient_forms', 'signed_when_completed', "signed_name IS NULL OR status = 'completed'");
        Constraint::in('patient_forms', 'signed_as', ['client', 'guardian']);
        Constraint::check('patient_forms', 'signed_as_when_signed', 'signed_as IS NULL OR signed_name IS NOT NULL');

        RowLevelSecurity::enable('patient_forms');
        Stamps::on('patient_forms');
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_forms');
    }
};
