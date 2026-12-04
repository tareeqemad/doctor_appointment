<?php

use App\Models\OrganizationSettings;
use App\Support\Database\Constraint;
use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const WHO = ['guardian', 'both', 'client'];

    public function up(): void
    {
        // How the clinic works (Settings): one row per clinic, a typed column per setting, its default
        // and its rules here. A setting that differs per visit type or location becomes a nullable
        // column on that table ("as the clinic") the day a clinic needs it, never a generic override.
        Schema::create('organization_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->unique()->constrained()->cascadeOnDelete();
            $table->smallInteger('slot_step_minutes')->default(15)->comment('booking times start every n minutes');
            $table->smallInteger('late_cancel_hours')->default(0)->comment('closer than this is a late cancellation (0 = no policy)');
            $table->smallInteger('follow_up_after_days')->default(21)->comment('an active client with no visit ahead this long after the last one needs a follow-up (0 = off)');
            $table->boolean('follow_up_to_inbox')->default(true)->comment('those clients go to the inbox on their own each morning (QueueClientFollowUps)');
            $table->string('note_format', 15)->default('soap')->comment('NoteFormat a new progress note starts in (the provider can switch)');
            $table->date('notes_from')->default(DB::raw('CURRENT_DATE'))->comment('visits from this day need a note (earlier ones live in the old system)');
            $table->boolean('ai_note_drafts')->default(false)->comment('a provider may have the model draft a note from their own summary (DraftNote); off until the clinic turns it on');
            $table->string('people_term', 10)->default('patient')->comment('PeopleTerm: what the screens call the people seen (patient | client)');
            $table->string('visit_term', 12)->default('visit')->comment('VisitTerm: what the screens call a booked time (visit | session | appointment)');
            $table->boolean('show_mrn')->default(true)->comment('record numbers on screens (a small practice may not use them)');
            $table->smallInteger('note_due_days')->default(3)->comment('a session\'s note is overdue this many days after it (Notes, the dashboard)');
            $table->string('late_cancel_policy', 200)->nullable()->comment('what applies then, in the clinic\'s words');
            $table->smallInteger('reminder_hours')->default(24)->comment('a text this long before each visit (0 = none)');
            $table->time('texts_from')->default('08:00')->comment('texts the clinic sends on its own (reminders, answers by its rules)');
            $table->time('texts_until')->default('21:00')->comment('go out only between these times, clinic time');
            $table->boolean('pulse_answers_texts')->default(false)->comment('Pulse converses with patients who text (needs approved crisis rules and the model\'s key)');
            $table->string('text_reply', 320)->nullable()->default(OrganizationSettings::DEFAULT_TEXT_REPLY)->comment('sent once when a patient\'s text opens a call-back (NULL = none)');
            $table->string('urgent_alert_phone', 16)->nullable()->comment('E.164: a clinician texted at once in a crisis (confirmed by a test text)');
            $table->string('identity_check', 20)->default('code_when_risky')->comment('IdentityCheck');
            $table->boolean('show_caller_name')->default(true)->comment('unverified callers\' names in the inbox');
            $table->smallInteger('approval_window_hours')->default(8)->comment('how long a visit request waits for an answer: working hours (BusinessClock), or until it starts');
            $table->string('unanswered_request', 12)->default('offer_times')->comment('UnansweredRequest: what happens to a request no one answered by then');
            // "New patients only" (ApprovalPolicy) books a returning patient at once when (DecideApproval):
            $table->smallInteger('returning_within_months')->default(36)->comment('seen within this long (36: the US established-patient rule)');
            $table->boolean('returning_same_provider')->default(true)->comment('by the provider they\'re booking with');
            $table->smallInteger('crisis_pause_days')->default(14)->comment('and no crisis call in this many days');
            $table->smallInteger('auto_approve_upcoming_limit')->default(3)->comment('and fewer visits ahead than this');
            $table->smallInteger('online_request_limit')->default(2)->comment('requests waiting at once per phone number, from the booking page');
            $table->string('request_alert_phone', 16)->nullable()->comment('E.164: texted (no patient details) when requests are about to run out of time');
            $table->smallInteger('request_alert_minutes')->default(60)->comment('how long before its deadline a request is raised (EscalateRequests)');
            $table->string('message_privacy', 10)->default('discreet')->comment('MessagePrivacy: how much a client\'s texts and emails say');
            $table->string('message_name', 30)->nullable()->comment('the name client messages start with (NULL: the clinic\'s)');
            // Clients under 18: who their messages go to (guardian | both | client), unless the client's own minor_messages says
            $table->string('minor_messages_child', 10)->default('guardian')->comment('under teen_from_age');
            $table->string('minor_messages_teen', 10)->default('both')->comment('from teen_from_age to 17');
            $table->smallInteger('teen_from_age')->default(12);
            // Superbills: what they print and when they are made (SuperbillSettings)
            $table->string('billing_email', 255)->nullable()->comment('printed on superbills (NULL: the clinic mailbox\'s)');
            $table->string('billing_address_line1', 200)->nullable()->comment('the address superbills print (NULL: the clinic\'s first location\'s)');
            $table->string('billing_address_line2', 200)->nullable();
            $table->string('billing_city', 100)->nullable();
            $table->char('billing_state', 2)->nullable();
            $table->string('billing_postal_code', 10)->nullable();
            $table->string('superbill_pay_to', 10)->default('practice')->comment('SuperbillPayTo: who the insurer pays (practice | provider | none = not printed)');
            $table->string('superbill_footer', 300)->nullable()->comment('a line printed at the bottom of every superbill');
            $table->boolean('superbill_signature')->default(true)->comment('superbills carry the provider\'s name as signature, with the date');
            $table->char('telehealth_place_of_service', 2)->default('10')->comment('place of service for a video session: 10 the client at home, 02 elsewhere');
            $table->smallInteger('superbill_monthly_day')->default(0)->comment('day of the month the last month\'s superbills are made for clients who get one monthly (0 = off; 29-31 = the month\'s last day)');
            $table->smallInteger('superbill_share_after_hours')->nullable()->comment('a monthly superbill goes to the client\'s portal this long after it is made (NULL = staff share it by hand)');
            $table->auditColumns();

            $table->comment('How a clinic works: one row per organization, a typed column per setting with its default.');
        });
        Constraint::check('organization_settings', 'valid_slot_step', 'slot_step_minutes IN (5, 10, 15, 20, 30, 60)');
        Constraint::check('organization_settings', 'hours_in_range', 'late_cancel_hours BETWEEN 0 AND 168 AND reminder_hours BETWEEN 0 AND 168');
        Constraint::in('organization_settings', 'follow_up_after_days', [0, 14, 21, 30, 45, 60]);
        Constraint::in('organization_settings', 'note_format', ['soap', 'dap', 'birp', 'narrative']);
        Constraint::in('organization_settings', 'people_term', ['patient', 'client']);
        Constraint::in('organization_settings', 'visit_term', ['visit', 'session', 'appointment']);
        Constraint::check('organization_settings', 'late_cancel_has_policy', 'late_cancel_hours = 0 OR late_cancel_policy IS NOT NULL');
        Constraint::check('organization_settings', 'valid_alert_phone', "urgent_alert_phone IS NULL OR urgent_alert_phone ~ '^\\+1[0-9]{10}$'");
        Constraint::in('organization_settings', 'identity_check', ['name_and_dob', 'code_when_risky', 'code_always']);
        Constraint::check('organization_settings', 'texting_hours_in_order', 'texts_from < texts_until');
        Constraint::check('organization_settings', 'valid_approval_window', 'approval_window_hours IN (2, 4, 8, 16, 24, 40)');
        Constraint::in('organization_settings', 'unanswered_request', ['offer_times', 'decline', 'approve']);
        Constraint::check('organization_settings', 'valid_returning_window', 'returning_within_months IN (6, 12, 24, 36, 60)');
        Constraint::check('organization_settings', 'valid_crisis_pause', 'crisis_pause_days IN (0, 7, 14, 30, 90)');
        Constraint::check('organization_settings', 'note_due_in_range', 'note_due_days BETWEEN 1 AND 30');
        Constraint::check('organization_settings', 'valid_upcoming_limit', 'auto_approve_upcoming_limit BETWEEN 1 AND 10');
        Constraint::check('organization_settings', 'valid_online_request_limit', 'online_request_limit BETWEEN 1 AND 10');
        Constraint::check('organization_settings', 'valid_request_alert_minutes', 'request_alert_minutes IN (30, 60, 120, 240)');
        Constraint::check('organization_settings', 'valid_request_alert_phone', "request_alert_phone IS NULL OR request_alert_phone ~ '^\\+1[0-9]{10}$'");
        Constraint::in('organization_settings', 'message_privacy', ['discreet', 'standard', 'detailed']);
        Constraint::in('organization_settings', 'minor_messages_child', self::WHO);
        Constraint::in('organization_settings', 'minor_messages_teen', self::WHO);
        Constraint::check('organization_settings', 'teen_age_between', 'teen_from_age BETWEEN 10 AND 17');
        Constraint::in('organization_settings', 'superbill_pay_to', ['practice', 'provider', 'none']);
        Constraint::in('organization_settings', 'telehealth_place_of_service', ['02', '10']);
        Constraint::check('organization_settings', 'valid_superbill_day', 'superbill_monthly_day BETWEEN 0 AND 31');
        Constraint::check('organization_settings', 'valid_superbill_share_after', 'superbill_share_after_hours IS NULL OR superbill_share_after_hours BETWEEN 0 AND 168');
        Constraint::check('organization_settings', 'billing_address_whole', 'billing_address_line1 IS NULL OR (billing_city IS NOT NULL AND billing_state IS NOT NULL AND billing_postal_code IS NOT NULL)');

        RowLevelSecurity::enable('organization_settings');
        Stamps::on('organization_settings');
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_settings');
    }
};
