<?php

use App\Models\ClinicSettings;
use App\Support\Database\Constraint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('name', 150);
            $table->string('legal_name', 200)->nullable();
            $table->string('npi', 10)->nullable();
            $table->text('ein')->nullable();                        // employer id number, encrypted
            $table->string('timezone', 64);                          // default for new locations; each location has its own
            $table->boolean('is_active')->default(true);
            $table->auditColumns();
        });

        // How the clinic works (Settings): one row per clinic, a typed column per setting, its default
        // and its rules here. A setting that differs per visit type or location becomes a nullable
        // column on that table ("as the clinic") the day a clinic needs it, never a generic override.
        Schema::create('clinic_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->unique()->constrained()->cascadeOnDelete();
            $table->smallInteger('slot_step_minutes')->default(15);           // booking times start every n minutes
            $table->smallInteger('late_cancel_hours')->default(0);            // closer than this is a late cancellation (0 = no policy)
            $table->smallInteger('follow_up_after_days')->default(21);        // an active client with no visit ahead this long after the last one needs a follow-up (0 = off)
            $table->boolean('follow_up_to_inbox')->default(true);              // those clients go to the inbox on their own each morning (QueueClientFollowUps)
            $table->string('note_format', 15)->default('soap');               // NoteFormat a new progress note starts in (the provider can switch)
            $table->date('notes_from')->default(DB::raw('CURRENT_DATE'));     // visits from this day need a note (earlier ones live in the old system)
            $table->boolean('ai_note_drafts')->default(false);              // a provider may have the model draft a note from their own summary (DraftNote); off until the clinic turns it on
            $table->string('people_term', 10)->default('patient');           // PeopleTerm: what the screens call the people seen (patient | client)
            $table->string('visit_term', 12)->default('visit');              // VisitTerm: what the screens call a booked time (visit | session | appointment)
            $table->boolean('show_mrn')->default(true);                       // record numbers on screens (a small practice may not use them)
            $table->smallInteger('note_due_days')->default(3);                // a session's note is overdue this many days after it (Notes, the dashboard)
            $table->string('late_cancel_policy', 200)->nullable();            // what applies then, in the clinic's words
            $table->smallInteger('reminder_hours')->default(24);              // a text this long before each visit (0 = none)
            $table->time('texts_from')->default('08:00');                     // texts the clinic sends on its own (reminders, answers by its rules)
            $table->time('texts_until')->default('21:00');                    // go out only between these times, in each client's own time zone
            $table->string('message_privacy', 10)->default('discreet');       // MessagePrivacy: how much a client's texts and emails say, unless the client chose otherwise
            $table->string('message_name', 30)->nullable();                   // the name client messages start with (a short, plain one, e.g. "WMG"); NULL: the clinic's name
            $table->boolean('pulse_answers_texts')->default(false);           // Pulse converses with patients who text (needs approved crisis rules and the model's key)
            $table->string('text_reply', 320)->nullable()->default(ClinicSettings::DEFAULT_TEXT_REPLY);   // sent once when a patient's text opens a call-back (NULL = none)
            $table->string('urgent_alert_phone', 16)->nullable();             // E.164: a clinician texted at once in a crisis (confirmed by a test text)
            $table->string('identity_check', 20)->default('code_when_risky'); // IdentityCheck
            $table->boolean('show_caller_name')->default(true);               // unverified callers' names in the inbox
            $table->smallInteger('approval_window_hours')->default(8);        // how long a visit request waits for an answer: working hours (BusinessClock), or until it starts
            $table->string('unanswered_request', 12)->default('offer_times'); // UnansweredRequest: what happens to a request no one answered by then
            // "New patients only" (ApprovalPolicy) books a returning patient at once when (DecideApproval):
            $table->smallInteger('returning_within_months')->default(36);     // seen within this long (36: the US established-patient rule)
            $table->boolean('returning_same_provider')->default(true);        // by the provider they're booking with
            $table->smallInteger('crisis_pause_days')->default(14);           // and no crisis call in this many days
            $table->smallInteger('auto_approve_upcoming_limit')->default(3);  // and fewer visits ahead than this
            $table->smallInteger('online_request_limit')->default(2);         // requests waiting at once per phone number, from the booking page
            $table->string('request_alert_phone', 16)->nullable();            // E.164: texted (no patient details) when requests are about to run out of time
            $table->smallInteger('request_alert_minutes')->default(60);       // how long before its deadline a request is raised (EscalateRequests)
            $table->auditColumns();
        });

        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->ulid('ulid')->unique();
            $table->string('name', 150);
            $table->string('address_line1', 200)->nullable();
            $table->string('address_line2', 200)->nullable();
            $table->string('city', 100)->nullable();
            $table->char('state', 2)->nullable();
            $table->string('postal_code', 10)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('timezone', 64);                          // IANA, e.g. America/New_York
            $table->boolean('is_active')->default(true);
            $table->auditColumns();

            $table->unique(['organization_id', 'name']);
        });

        Schema::create('organization_user', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->foreignId('user_id')->index()->constrained()->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestampTz('invited_at')->nullable();
            $table->timestampTz('joined_at')->nullable();
            $table->auditColumns();

            $table->unique(['organization_id', 'user_id']);
        });

        // organization_id NULL = built-in role offered to every organization.
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->string('slug', 100);
            $table->jsonb('permissions');                            // ["appointments.book", "tasks.claim"]
            $table->boolean('is_system')->default(false);
            $table->auditColumns();

            $table->unique(['organization_id', 'slug'])->nullsNotDistinct();
        });

        Schema::create('organization_user_role', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('organization_user_id', 'organization_user', 'cascade');
            $table->foreignId('role_id')->index()->constrained()->restrictOnDelete();
            $table->tenantForeignId('location_id', 'locations')->nullable();   // NULL = every location
            $table->auditColumns();

            $table->unique(['organization_user_id', 'role_id', 'location_id'])->nullsNotDistinct();
        });

        Schema::create('providers', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->ulid('ulid')->unique();
            $table->foreignId('user_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('credential_suffix', 30)->nullable();     // MD, DO, NP, PA (code from constants: provider_credentials)
            $table->string('specialty', 100)->nullable();            // code from constants: specialties
            $table->string('npi', 10)->nullable();
            $table->char('color', 7)->nullable();
            $table->boolean('is_bookable')->default(true);
            $table->string('new_patient_policy', 20)->default('anyone');      // anyone | referral_only | existing_family | closed
            $table->integer('target_panel_size')->nullable();
            $table->string('telehealth_url', 255)->nullable();       // the provider's own video room (Doxy.me, Zoom …)
            $table->boolean('is_active')->default(true);
            $table->auditColumns();
        });

        // Where a provider may practise. A telehealth visit needs a license in the patient's state.
        Schema::create('provider_licenses', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('provider_id', 'providers', 'cascade');
            $table->char('state', 2);
            $table->string('license_number', 50)->nullable();
            $table->date('expires_on')->nullable();
            $table->auditColumns();

            $table->unique(['provider_id', 'state']);
        });

        Schema::create('location_provider', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('location_id', 'locations', 'cascade');
            $table->tenantForeignId('provider_id', 'providers', 'cascade');
            $table->auditColumns();

            $table->unique(['location_id', 'provider_id']);
        });

        Constraint::in('clinic_settings', 'message_privacy', ['discreet', 'standard', 'detailed']);
        Constraint::in('providers', 'new_patient_policy', ['anyone', 'referral_only', 'existing_family', 'closed']);
        Constraint::check('providers', 'valid_npi', "npi IS NULL OR npi ~ '^[0-9]{10}$'");
        Constraint::check('providers', 'valid_color', "color IS NULL OR color ~ '^#[0-9A-Fa-f]{6}$'");
        Constraint::check('organizations', 'valid_npi', "npi IS NULL OR npi ~ '^[0-9]{10}$'");
        Constraint::check('clinic_settings', 'valid_slot_step', 'slot_step_minutes IN (5, 10, 15, 20, 30, 60)');
        Constraint::check('clinic_settings', 'hours_in_range', 'late_cancel_hours BETWEEN 0 AND 168 AND reminder_hours BETWEEN 0 AND 168');
        Constraint::in('clinic_settings', 'follow_up_after_days', [0, 14, 21, 30, 45, 60]);
        Constraint::in('clinic_settings', 'note_format', ['soap', 'dap', 'birp', 'narrative']);
        Constraint::in('clinic_settings', 'people_term', ['patient', 'client']);
        Constraint::in('clinic_settings', 'visit_term', ['visit', 'session', 'appointment']);
        Constraint::check('clinic_settings', 'late_cancel_has_policy', 'late_cancel_hours = 0 OR late_cancel_policy IS NOT NULL');
        Constraint::check('clinic_settings', 'valid_alert_phone', "urgent_alert_phone IS NULL OR urgent_alert_phone ~ '^\\+1[0-9]{10}$'");
        Constraint::in('clinic_settings', 'identity_check', ['name_and_dob', 'code_when_risky', 'code_always']);
        Constraint::check('clinic_settings', 'texting_hours_in_order', 'texts_from < texts_until');
        Constraint::check('clinic_settings', 'valid_approval_window', 'approval_window_hours IN (2, 4, 8, 16, 24, 40)');
        Constraint::in('clinic_settings', 'unanswered_request', ['offer_times', 'decline', 'approve']);
        Constraint::check('clinic_settings', 'valid_returning_window', 'returning_within_months IN (6, 12, 24, 36, 60)');
        Constraint::check('clinic_settings', 'valid_crisis_pause', 'crisis_pause_days IN (0, 7, 14, 30, 90)');
        Constraint::check('clinic_settings', 'note_due_in_range', 'note_due_days BETWEEN 1 AND 30');
        Constraint::check('clinic_settings', 'valid_upcoming_limit', 'auto_approve_upcoming_limit BETWEEN 1 AND 10');
        Constraint::check('clinic_settings', 'valid_online_request_limit', 'online_request_limit BETWEEN 1 AND 10');
        Constraint::check('clinic_settings', 'valid_request_alert_minutes', 'request_alert_minutes IN (30, 60, 120, 240)');
        Constraint::check('clinic_settings', 'valid_request_alert_phone', "request_alert_phone IS NULL OR request_alert_phone ~ '^\\+1[0-9]{10}$'");
        Constraint::check('provider_licenses', 'valid_state', "state ~ '^[A-Z]{2}$'");
        Constraint::check('providers', 'valid_telehealth_url', "telehealth_url IS NULL OR telehealth_url ~ '^https://'");
        Constraint::check('locations', 'valid_state', "state IS NULL OR state ~ '^[A-Z]{2}$'");
        Constraint::uniqueWhere('providers', 'one_per_user', 'organization_id, user_id', 'user_id IS NOT NULL');
        Constraint::sameOrganization('organization_user_role', 'role_id', 'roles');
    }

    public function down(): void
    {
        Schema::dropIfExists('clinic_settings');
        Schema::dropIfExists('location_provider');
        Schema::dropIfExists('provider_licenses');
        Schema::dropIfExists('providers');
        Schema::dropIfExists('organization_user_role');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('organization_user');
        Schema::dropIfExists('locations');
        Schema::dropIfExists('organizations');

    }
};
