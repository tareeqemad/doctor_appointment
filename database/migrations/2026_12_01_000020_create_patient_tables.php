<?php

use App\Support\Database\Constraint;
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
    public function up(): void
    {
        Schema::create('patients', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->ulid('ulid')->unique();                          // public identifier used in URLs
            $table->string('mrn', 20);
            $table->string('first_name', 100);
            $table->string('middle_name', 100)->nullable();
            $table->string('last_name', 100);
            $table->string('preferred_name', 100)->nullable();
            $table->date('date_of_birth');
            $table->string('sex_at_birth', 20)->default('unknown');
            $table->string('gender_identity', 50)->nullable();       // code from constants: gender_identities
            $table->string('preferred_language', 10)->default('en'); // code from constants: languages
            $table->string('preferred_contact_channel', 10)->nullable();   // sms | voice | email
            $table->string('message_privacy', 10)->nullable();       // MessagePrivacy they asked for (HIPAA: confidential communications); NULL: the clinic's
            $table->tenantForeignId('primary_provider_id', 'providers')->nullable();
            $table->string('referral_source', 40)->nullable();      // how they found the clinic: code from constants: referral_sources
            $table->text('referral_note')->nullable();               // encrypted: who referred them, in the clinic's words
            $table->string('status', 20)->default('active');
            $table->date('ended_care_on')->nullable();               // care ended (EndCare): the chart is inactive since then
            $table->string('ended_care_reason', 40)->nullable();     // why: code from constants: ended_care_reasons
            $table->date('deceased_on')->nullable();
            $table->unsignedBigInteger('merged_into_patient_id')->nullable();   // a duplicate chart merged into another (MergePatients): kept for its history, hidden from lists
            $table->timestampTz('merged_at')->nullable();
            $table->auditColumns();
            $table->softDeletesTz();                                 // clinical records are never hard-deleted

            $table->unique(['organization_id', 'mrn']);
            $table->index(['organization_id', 'last_name', 'first_name']);
            $table->index(['organization_id', 'date_of_birth']);
            $table->index(['organization_id', 'status']);
            $table->index(['organization_id', 'referral_source', 'created_at']);   // where new clients come from (Clients → Journey)
        });

        Schema::create('patient_identifiers', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('patient_id', 'patients');
            $table->string('identifier_type', 30);                   // legacy_chart_number | external_system_id | drivers_license
            $table->string('source_system', 100)->nullable();
            $table->text('value');                                   // encrypted
            $table->char('value_hash', 64);
            $table->boolean('is_active')->default(true);
            $table->auditColumns();

            $table->unique(['organization_id', 'identifier_type', 'source_system', 'value_hash'])->nullsNotDistinct();
        });

        Schema::create('patient_phones', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('patient_id', 'patients');
            $table->string('phone_type', 10);                        // mobile | home | work
            $table->text('number');                                  // encrypted, E.164
            $table->char('number_hash', 64);
            $table->boolean('is_primary')->default(false);
            $table->boolean('can_receive_sms')->default(false);
            $table->auditColumns();

            $table->index(['organization_id', 'number_hash']);
            $table->unique(['patient_id', 'number_hash']);
        });

        Schema::create('patient_emails', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('patient_id', 'patients');
            $table->text('email');                                   // encrypted
            $table->char('email_hash', 64);
            $table->boolean('is_primary')->default(false);
            $table->boolean('can_receive_email')->default(false);    // the patient agreed to the clinic's emails at this address (patient_consents has when and how)
            $table->auditColumns();

            $table->index(['organization_id', 'email_hash']);
        });

        Schema::create('patient_addresses', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('patient_id', 'patients');
            $table->string('address_type', 10);                      // home | mailing
            $table->text('address_line1')->nullable();               // encrypted
            $table->text('address_line2')->nullable();               // encrypted
            $table->string('city', 100)->nullable();
            $table->char('state', 2)->nullable();
            $table->string('postal_code', 10)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->auditColumns();
        });

        Schema::create('patient_contacts', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('patient_id', 'patients');
            $table->text('full_name');                               // encrypted
            $table->string('relationship', 30);
            $table->text('phone')->nullable();                       // encrypted
            $table->boolean('is_emergency_contact')->default(false);
            $table->boolean('is_guardian')->default(false);
            $table->boolean('is_guarantor')->default(false);
            $table->auditColumns();
        });

        Schema::create('patient_documents', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->ulid('ulid')->unique();
            $table->tenantForeignId('patient_id', 'patients');
            $table->string('category', 30);                          // legacy_record | insurance_card | photo_id | consent_form | lab_result | referral_letter
            $table->string('source', 20);                            // staff | patient_upload | import | generated
            $table->text('file_path');
            $table->string('mime_type', 100);
            $table->bigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->boolean('is_patient_visible')->default(false);
            $table->timestampTz('released_at')->nullable();
            $table->string('sensitivity_category', 30)->nullable();
            $table->auditColumns();
            $table->softDeletesTz();
        });

        // Append-only: every decision is a new row; the latest row per consent_type is the patient's current choice.
        Schema::create('patient_consents', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('patient_id', 'patients', index: false);   // covered by (organization_id, patient_id, consent_type, decided_at)
            $table->string('consent_type', 30);                      // sms | email | voice_calls | call_recording | ai_communication | privacy_notice
            $table->string('purpose', 20)->nullable();               // appointment | care | billing | marketing
            $table->boolean('is_granted');                           // false = the patient said no or withdrew
            $table->string('disclosure_version', 20)->nullable();    // the wording they agreed to (required when granted)
            $table->string('source', 20);                            // staff | agent | patient_link | sms_reply | import
            $table->timestampTz('decided_at');
            $table->unsignedBigInteger('evidence_patient_message_id')->nullable();   // FK added once patient_messages exists
            $table->auditColumns();

            $table->index(['organization_id', 'patient_id', 'consent_type', 'decided_at']);
            $table->index(['organization_id', 'evidence_patient_message_id']);
        });

        Constraint::in('patients', 'sex_at_birth', ['female', 'male', 'unknown']);
        Constraint::in('patients', 'status', ['active', 'inactive', 'deceased']);
        Constraint::in('patients', 'preferred_contact_channel', ['voice', 'sms', 'email', 'web']);
        Constraint::in('patients', 'message_privacy', ['discreet', 'standard', 'detailed']);
        Constraint::in('patient_identifiers', 'identifier_type', ['legacy_chart_number', 'external_system_id', 'drivers_license']);
        Constraint::in('patient_documents', 'category', ['legacy_record', 'insurance_card', 'photo_id', 'consent_form', 'lab_result', 'referral_letter']);
        Constraint::in('patient_documents', 'source', ['staff', 'patient_upload', 'import', 'generated']);
        Constraint::in('patient_consents', 'consent_type', ['sms', 'email', 'voice_calls', 'call_recording', 'ai_communication', 'privacy_notice']);
        Constraint::in('patient_consents', 'purpose', ['appointment', 'care', 'billing', 'marketing']);
        Constraint::in('patient_consents', 'source', ['staff', 'agent', 'patient_link', 'sms_reply', 'import']);
        Constraint::check('patient_consents', 'granted_has_disclosure', 'NOT is_granted OR disclosure_version IS NOT NULL');
        Constraint::check('patients', 'deceased_has_date', "status <> 'deceased' OR deceased_on IS NOT NULL");

        Constraint::uniqueWhere('patient_phones', 'one_primary', 'patient_id', 'is_primary');
        Constraint::uniqueWhere('patient_emails', 'one_primary', 'patient_id', 'is_primary');
        Constraint::uniqueWhere('patient_addresses', 'one_primary', 'patient_id', 'is_primary');
        Schema::table('patients', function (Blueprint $table) {
            $table->foreign(['organization_id', 'merged_into_patient_id'])->references(['organization_id', 'id'])->on('patients')->restrictOnDelete();
        });
        Constraint::check('patients', 'merged_with_time', '(merged_into_patient_id IS NULL) = (merged_at IS NULL)');
        // a chart's "merged into this chart" list: only the few merged charts are indexed
        DB::statement('CREATE INDEX patients_merged_into ON patients (organization_id, merged_into_patient_id) WHERE merged_into_patient_id IS NOT NULL');
        Constraint::check('patients', 'ended_care_with_reason', '(ended_care_on IS NULL) = (ended_care_reason IS NULL)');
        Constraint::check('patients', 'ended_care_is_inactive', "ended_care_on IS NULL OR status = 'inactive'");
        Constraint::check('patients', 'not_merged_into_itself', 'merged_into_patient_id IS NULL OR merged_into_patient_id <> id');

        // A couple or a family seen together. Each person keeps their own chart (their own sessions stay
        // theirs alone); the sessions they have together, and the notes of those, belong to the group.
        Schema::create('client_groups', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->ulid('ulid')->unique();
            $table->string('kind', 10);                                          // ClientGroupKind: couple | family
            $table->tenantForeignId('primary_patient_id', 'patients');           // the main contact: texted and billed for every session together
            $table->date('ended_on')->nullable();                                // no longer seen together (their charts and notes stay)
            $table->auditColumns();

            $table->unique(['organization_id', 'id', 'primary_patient_id']);   // what a session together points at: its contact is this one
        });

        Schema::create('client_group_members', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('client_group_id', 'client_groups', 'cascade', index: false);   // the unique index below covers it
            $table->tenantForeignId('patient_id', 'patients');
            $table->auditColumns();

            $table->unique(['organization_id', 'client_group_id', 'patient_id']);   // each person once; and what visits point at (below)
        });

        // The main contact is one of the group (checked at commit: a group is made, then its people).
        Schema::table('client_groups', function (Blueprint $table) {
            $table->foreign(['organization_id', 'id', 'primary_patient_id'], 'client_groups_primary_is_member')
                ->references(['organization_id', 'client_group_id', 'patient_id'])->on('client_group_members')
                ->deferrable()->initiallyImmediate(false);   // initially deferred
        });
        Constraint::in('client_groups', 'kind', ['couple', 'family']);

        // Two charts someone looked at and said are different people: not suggested as duplicates again.
        Schema::create('patient_duplicate_dismissals', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('patient_id', 'patients', 'cascade', index: false);   // the lower id of the two
            $table->tenantForeignId('other_patient_id', 'patients', 'cascade');
            $table->auditColumns();

            $table->unique(['patient_id', 'other_patient_id']);
        });
        Constraint::check('patient_duplicate_dismissals', 'pair_in_order', 'patient_id < other_patient_id');
        Constraint::check('patient_addresses', 'dates_in_order', 'ends_on IS NULL OR starts_on IS NULL OR ends_on >= starts_on');
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_consents');
        Schema::dropIfExists('patient_documents');
        Schema::dropIfExists('patient_contacts');
        Schema::dropIfExists('patient_addresses');
        Schema::dropIfExists('patient_emails');
        Schema::dropIfExists('patient_phones');
        Schema::dropIfExists('patient_identifiers');
        Schema::dropIfExists('patient_duplicate_dismissals');
        Schema::table('client_groups', fn (Blueprint $table) => $table->dropForeign('client_groups_primary_is_member'));
        Schema::dropIfExists('client_group_members');
        Schema::dropIfExists('client_groups');
        Schema::dropIfExists('patients');
    }
};
