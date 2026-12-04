<?php

use App\Support\Database\Constraint;
use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Patient links and messages. No patient account in P1: a signed link opens one
 * appointment or one form and never shows clinical data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->char('token_hash', 64)->unique();
            $table->string('purpose', 25)->comment('appointment_action | slot_offer | intake | check_in | follow_up_booking | portal_invite');
            $table->tenantForeignId('patient_id', 'patients');
            $table->tenantForeignId('appointment_id', 'appointments')->nullable();
            $table->tenantForeignId('follow_up_request_id', 'follow_up_requests')->nullable();
            $table->tenantForeignId('patient_access_grant_id', 'patient_access_grants')->nullable()->comment('portal_invite: the grant it opens');
            $table->jsonb('scopes');
            $table->boolean('is_step_up_required')->default(false);
            $table->timestampTz('stepped_up_at')->nullable();
            $table->smallInteger('failed_step_ups')->default(0)->comment('wrong answers to the step-up check (a link that guesses too often is revoked)');
            $table->smallInteger('max_uses')->nullable();
            $table->smallInteger('use_count')->default(0);
            $table->string('created_by_type', 15)->comment('staff | agent | system');
            $table->timestampTz('expires_at');
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampTz('last_used_at')->nullable();
            $table->auditColumns();

            $table->comment('A private link sent to a patient for one visit or form (hash only). Never shows clinical data.');
        });

        Schema::table('identity_verifications', function (Blueprint $table) {
            $table->foreign(['organization_id', 'patient_access_token_id'])
                ->references(['organization_id', 'id'])->on('patient_access_tokens')->restrictOnDelete();
        });

        // A link or a form about a session is for one of its people (its contact, or a partner or family member).
        Schema::table('patient_access_tokens', function (Blueprint $blueprint) {
            $blueprint->foreign(['organization_id', 'appointment_id', 'patient_id'], 'patient_access_tokens_appointment_id_agrees')
                ->references(['organization_id', 'appointment_id', 'patient_id'])->on('appointment_attendees')
                ->deferrable()->initiallyImmediate();   // a merge (MergePatients) moves both and drops a person counted twice, checked at commit (no action, not restrict)
        });

        Constraint::in('patient_access_tokens', 'purpose', ['appointment_action', 'slot_offer', 'intake', 'check_in', 'follow_up_booking', 'portal_invite']);
        Constraint::in('patient_access_tokens', 'created_by_type', ['staff', 'agent', 'patient_link', 'system']);
        Constraint::check('patient_access_tokens', 'invite_names_grant', "(purpose = 'portal_invite') = (patient_access_grant_id IS NOT NULL)");
        Constraint::check('patient_access_tokens', 'valid_failed_step_ups', 'failed_step_ups >= 0');
        Constraint::check('patient_access_tokens', 'uses_within_limit', 'max_uses IS NULL OR use_count <= max_uses');

        RowLevelSecurity::enable('patient_access_tokens');
        Stamps::on('patient_access_tokens');
    }

    public function down(): void
    {
        Schema::table('identity_verifications', function (Blueprint $table) {
            $table->dropForeign('identity_verifications_organization_id_patient_access_token_id_foreign');
        });
        Schema::dropIfExists('patient_access_tokens');
    }
};
