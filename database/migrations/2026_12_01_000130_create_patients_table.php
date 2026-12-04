<?php

use App\Support\Database\Constraint;
use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The patient file. Contact details live in child tables, encrypted,
 * and are searched by their *_hash blind index (App\Support\BlindIndex).
 */
return new class extends Migration
{
    private const WHO = ['guardian', 'both', 'client'];

    public function up(): void
    {
        Schema::create('patients', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->ulid('ulid')->unique()->comment('public identifier used in URLs');
            $table->string('mrn', 20);
            $table->string('first_name', 100);
            $table->string('middle_name', 100)->nullable();
            $table->string('last_name', 100);
            $table->string('preferred_name', 100)->nullable();
            $table->string('pronouns', 40)->nullable();
            $table->date('date_of_birth')->nullable()->comment('NULL until known: a client invited to the portal with only their name and email gives it there');
            $table->string('sex_at_birth', 20)->default('unknown');
            $table->string('gender_identity', 50)->nullable()->comment('code from constants: gender_identities');
            $table->string('preferred_language', 10)->default('en')->comment('code from constants: languages');
            $table->string('preferred_contact_channel', 10)->nullable()->comment('sms | voice | email');
            $table->string('message_privacy', 10)->nullable()->comment('MessagePrivacy for this client (NULL: the clinic\'s)');
            $table->string('minor_messages', 10)->nullable()->comment('under 18: who their messages go to, guardian | both | client (NULL: the clinic\'s default for their age)');
            $table->tenantForeignId('primary_provider_id', 'providers')->nullable();
            $table->boolean('has_monthly_superbill')->default(false)->comment('a superbill for the last month\'s sessions is made on the clinic\'s day (organization_settings.superbill_monthly_day)');
            $table->string('referral_source', 40)->nullable()->comment('how they found the clinic: code from constants: referral_sources');
            $table->text('referral_note')->nullable()->comment('encrypted: who referred them, in the clinic\'s words');
            $table->string('status', 20)->default('active');
            $table->date('ended_care_on')->nullable()->comment('care ended (EndCare): the chart is inactive since then');
            $table->string('ended_care_reason', 40)->nullable()->comment('why: code from constants: ended_care_reasons');
            $table->date('deceased_on')->nullable();
            $table->unsignedBigInteger('merged_into_patient_id')->nullable()->comment('a duplicate chart merged into another (MergePatients): kept for its history, hidden from lists');
            $table->timestampTz('merged_at')->nullable();
            $table->auditColumns();
            // clinical records are never hard-deleted
            $table->softDeletesTz();

            $table->unique(['organization_id', 'mrn']);
            $table->index(['organization_id', 'last_name', 'first_name']);
            $table->index(['organization_id', 'date_of_birth']);
            $table->index(['organization_id', 'status']);
            // where new clients come from (Clients → Journey)
            $table->index(['organization_id', 'referral_source', 'created_at']);
            $table->foreign(['organization_id', 'merged_into_patient_id'])->references(['organization_id', 'id'])->on('patients')->restrictOnDelete();

            $table->comment('The patient file: the person receiving care, at the centre of the model.');
        });

        Constraint::in('patients', 'sex_at_birth', ['female', 'male', 'unknown']);
        Constraint::in('patients', 'status', ['active', 'inactive', 'deceased']);
        Constraint::in('patients', 'preferred_contact_channel', ['voice', 'sms', 'email', 'web']);
        Constraint::in('patients', 'message_privacy', ['discreet', 'standard', 'detailed']);
        Constraint::in('patients', 'minor_messages', self::WHO);
        Constraint::check('patients', 'deceased_has_date', "status <> 'deceased' OR deceased_on IS NOT NULL");
        Constraint::check('patients', 'merged_with_time', '(merged_into_patient_id IS NULL) = (merged_at IS NULL)');
        // a chart's "merged into this chart" list: only the few merged charts are indexed
        DB::statement('CREATE INDEX patients_merged_into ON patients (organization_id, merged_into_patient_id) WHERE merged_into_patient_id IS NOT NULL');
        Constraint::check('patients', 'ended_care_with_reason', '(ended_care_on IS NULL) = (ended_care_reason IS NULL)');
        Constraint::check('patients', 'ended_care_is_inactive', "ended_care_on IS NULL OR status = 'inactive'");
        Constraint::check('patients', 'not_merged_into_itself', 'merged_into_patient_id IS NULL OR merged_into_patient_id <> id');

        RowLevelSecurity::enable('patients');
        Stamps::on('patients');
    }

    public function down(): void
    {
        Schema::dropIfExists('patients');
    }
};
