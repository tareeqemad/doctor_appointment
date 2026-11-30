<?php

use App\Support\Database\Constraint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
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
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->ulid('ulid')->unique();
            $table->tenantForeignId('patient_id', 'patients', index: false);    // covered by (organization_id, patient_id, starts_at)
            $table->tenantForeignId('provider_id', 'providers', index: false);  // covered by (organization_id, provider_id, starts_at)
            $table->tenantForeignId('location_id', 'locations', index: false);  // covered by (organization_id, location_id, starts_at)
            $table->tenantForeignId('appointment_type_id', 'appointment_types');
            $table->tenantForeignId('visit_reason_id', 'visit_reasons')->nullable();
            $table->tenantForeignId('rescheduled_from_appointment_id', 'appointments')->nullable();
            $table->string('status', 20);
            $table->tenantForeignId('visit_stage_id', 'visit_stages')->nullable();    // current step of the visit flow
            $table->string('visit_mode', 15)->default('in_person');     // in_person | telehealth
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->smallInteger('buffer_before_minutes')->default(0);  // copied from the type at booking
            $table->smallInteger('buffer_after_minutes')->default(0);
            $table->smallInteger('concurrency_slot')->default(1);       // 1..max_concurrent of the block (at most 10)
            $table->boolean('is_overbooked')->default(false);
            $table->boolean('is_new_patient')->default(false);
            $table->string('continuity_match', 15)->nullable();         // own_pcp | care_team | other
            $table->text('patient_note')->nullable();                   // encrypted, patient's words
            $table->string('booked_by_type', 15);                       // staff | agent | patient_link | system (imports)
            $table->foreignId('booked_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('agent_conversation_id')->nullable();         // FK added by the agent migration; the channel is on the conversation
            $table->string('idempotency_key', 100)->nullable();
            $table->timestampTz('hold_expires_at')->nullable();         // pending: hold ends; requested: approval deadline
            $table->timestampTz('approved_at')->nullable();
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('confirmed_at')->nullable();
            $table->string('confirmation_method', 15)->nullable();      // staff | sms_reply | link | agent_call
            $table->timestampTz('checked_in_at')->nullable();
            $table->string('check_in_method', 15)->nullable();          // front_desk | sms_keyword | link | kiosk
            $table->timestampTz('roomed_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampTz('checked_out_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->string('cancelled_by_party', 10)->nullable();       // patient | clinic
            $table->foreignId('cancelled_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('cancellation_reason', 50)->nullable();      // code from constants: cancellation_reasons
            $table->decimal('no_show_risk_score', 4, 3)->nullable();
            $table->boolean('has_rule_override')->default(false);
            $table->integer('lock_version')->default(0);
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->unique(['organization_id', 'idempotency_key']);
            $table->index(['organization_id', 'provider_id', 'starts_at']);
            $table->index(['organization_id', 'patient_id', 'starts_at']);
            $table->index(['organization_id', 'location_id', 'starts_at']);
        });

        // The hold sweeper only looks at rows that still hold time.
        DB::statement("CREATE INDEX appointments_open_holds ON appointments (hold_expires_at) WHERE status IN ('pending', 'requested')");

        $this->protectAppointmentTime();

        Schema::create('appointment_rule_overrides', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('appointment_id', 'appointments', 'cascade');
            $table->string('rule_code', 40);                         // block_kind | max_per_period | min_notice | overbook | payer_not_accepted
            $table->tenantForeignId('scheduling_rule_id', 'scheduling_rules')->nullable();
            $table->string('override_reason', 255);
            $table->foreignId('overridden_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('overridden_at');
            $table->timestampsTz();
        });

        Schema::create('appointment_status_changes', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('appointment_id', 'appointments');
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->string('changed_by_type', 15);                   // staff | agent | patient_link | system
            $table->foreignId('changed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('reason', 255)->nullable();
            $table->timestampTz('changed_at');
            $table->timestampsTz();
        });

        Schema::create('appointment_stage_changes', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('appointment_id', 'appointments');
            $table->tenantForeignId('from_visit_stage_id', 'visit_stages')->nullable();
            $table->tenantForeignId('to_visit_stage_id', 'visit_stages');
            $table->foreignId('changed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('changed_at');
            $table->timestampsTz();
        });

        Schema::create('waitlist_entries', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('patient_id', 'patients');
            $table->tenantForeignId('appointment_type_id', 'appointment_types');
            $table->tenantForeignId('provider_id', 'providers')->nullable();       // NULL = any provider
            $table->tenantForeignId('location_id', 'locations')->nullable();
            $table->date('earliest_on');
            $table->date('latest_on')->nullable();
            $table->jsonb('preferred_days')->nullable();             // [1,3,5]
            $table->time('preferred_start_time')->nullable();
            $table->time('preferred_end_time')->nullable();
            $table->tenantForeignId('current_appointment_id', 'appointments')->nullable();
            $table->string('status', 15);                            // waiting | offered | booked | removed
            $table->timestampsTz();

            $table->index(['organization_id', 'status', 'appointment_type_id']);
        });

        Schema::create('waitlist_offers', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('waitlist_entry_id', 'waitlist_entries', 'cascade');
            $table->tenantForeignId('provider_id', 'providers');
            $table->timestampTz('starts_at');
            $table->string('channel', 10);
            $table->timestampTz('sent_at');
            $table->timestampTz('expires_at');
            $table->timestampTz('responded_at')->nullable();
            $table->string('response', 10)->nullable();              // accepted | declined | expired
            $table->tenantForeignId('appointment_id', 'appointments')->nullable();
            $table->timestampsTz();

            $table->unique(['waitlist_entry_id', 'starts_at']);
        });

        // "Come back in 3 months" that is not booked yet (recall).
        Schema::create('follow_up_requests', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('patient_id', 'patients');
            $table->tenantForeignId('ordering_provider_id', 'providers')->nullable();
            $table->tenantForeignId('provider_id', 'providers')->nullable();       // NULL = anyone on the care team
            $table->tenantForeignId('appointment_type_id', 'appointment_types');
            $table->tenantForeignId('visit_reason_id', 'visit_reasons')->nullable();
            $table->string('source', 20);                            // checkout | protocol | manual | no_show | clinic_cancellation
            $table->date('due_on');
            $table->date('window_starts_on');
            $table->date('window_ends_on');
            $table->string('urgency', 10)->default('routine');       // routine | soon | same_day
            $table->string('status', 15);                            // open | contacted | scheduled | completed | declined | expired | cancelled
            $table->tenantForeignId('appointment_id', 'appointments')->nullable()->unique(); // the visit that fulfils it: the only link between the two
            $table->string('closed_reason', 100)->nullable();
            $table->boolean('can_patient_self_schedule')->default(true);
            $table->boolean('is_offerable_by_agent')->default(true);
            $table->timestampsTz();

            $table->index(['organization_id', 'status', 'due_on']);
        });

        Schema::create('follow_up_outreach_attempts', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('follow_up_request_id', 'follow_up_requests', 'cascade');
            $table->string('channel', 10);
            $table->string('outcome', 20);                           // reached | no_answer | left_message | declined | booked
            $table->string('attempted_by_type', 15);                 // staff | agent | system
            $table->foreignId('attempted_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('agent_conversation_id')->nullable();        // FK added by the agent migration
            $table->unsignedBigInteger('patient_message_id')->nullable();           // FK added by the links migration
            $table->timestampTz('attempted_at');
            $table->timestampsTz();

            $table->index(['organization_id', 'patient_message_id']);
        });

        Constraint::in('appointment_rule_overrides', 'rule_code', ['block_kind', 'max_per_period', 'min_notice', 'overbook', 'payer_not_accepted']);
        Constraint::in('appointment_status_changes', 'from_status', ['requested', 'pending', 'confirmed', 'checked_in', 'completed', 'cancelled', 'no_show', 'expired']);
        Constraint::in('appointment_status_changes', 'to_status', ['requested', 'pending', 'confirmed', 'checked_in', 'completed', 'cancelled', 'no_show', 'expired']);
        Constraint::in('appointment_status_changes', 'changed_by_type', ['staff', 'agent', 'patient_link', 'system']);
        Constraint::in('waitlist_entries', 'status', ['waiting', 'offered', 'booked', 'removed']);
        Constraint::check('waitlist_entries', 'dates_in_order', 'latest_on IS NULL OR latest_on >= earliest_on');
        Constraint::check('waitlist_entries', 'times_in_order', 'preferred_end_time IS NULL OR preferred_start_time IS NULL OR preferred_end_time > preferred_start_time');
        Constraint::in('waitlist_offers', 'channel', ['voice', 'sms', 'email', 'web']);
        Constraint::in('waitlist_offers', 'response', ['accepted', 'declined', 'expired']);
        Constraint::in('follow_up_requests', 'source', ['checkout', 'protocol', 'manual', 'no_show', 'clinic_cancellation']);
        Constraint::in('follow_up_requests', 'urgency', ['routine', 'soon', 'same_day']);
        Constraint::in('follow_up_requests', 'status', ['open', 'contacted', 'scheduled', 'completed', 'declined', 'expired', 'cancelled']);
        Constraint::check('follow_up_requests', 'window_in_order', 'window_ends_on >= window_starts_on');
        Constraint::check('follow_up_requests', 'scheduled_has_appointment', "status NOT IN ('scheduled', 'completed') OR appointment_id IS NOT NULL");
        Constraint::in('follow_up_outreach_attempts', 'channel', ['voice', 'sms', 'email', 'web']);
        Constraint::in('follow_up_outreach_attempts', 'outcome', ['reached', 'no_answer', 'left_message', 'declined', 'booked']);
        Constraint::in('follow_up_outreach_attempts', 'attempted_by_type', ['staff', 'agent', 'patient_link', 'system']);
    }

    /**
     * blocked_range = [starts_at - buffer_before, ends_at + buffer_after), kept by a trigger
     * (a generated column can't use timestamptz arithmetic, which is not immutable).
     */
    private function protectAppointmentTime(): void
    {
        DB::statement('ALTER TABLE appointments ADD COLUMN blocked_range tstzrange NOT NULL');

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION appointments_set_blocked_range() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                NEW.blocked_range := tstzrange(
                    NEW.starts_at - make_interval(mins => NEW.buffer_before_minutes),
                    NEW.ends_at + make_interval(mins => NEW.buffer_after_minutes),
                    '[)'
                );
                RETURN NEW;
            END $$
        SQL);

        DB::statement(<<<'SQL'
            CREATE TRIGGER appointments_blocked_range
            BEFORE INSERT OR UPDATE
            ON appointments FOR EACH ROW EXECUTE FUNCTION appointments_set_blocked_range()
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE appointments ADD CONSTRAINT appointments_no_overlap
            EXCLUDE USING gist (
                organization_id WITH =,
                provider_id WITH =,
                concurrency_slot WITH =,
                blocked_range WITH &&
            ) WHERE (status IN ('requested', 'pending', 'confirmed', 'checked_in') AND NOT is_overbooked AND deleted_at IS NULL)
        SQL);

        Constraint::in('appointments', 'status', ['requested', 'pending', 'confirmed', 'checked_in', 'completed', 'cancelled', 'no_show', 'expired']);
        Constraint::in('appointments', 'visit_mode', ['in_person', 'telehealth']);
        Constraint::in('appointments', 'booked_by_type', ['staff', 'agent', 'patient_link', 'system']);
        Constraint::in('appointments', 'cancelled_by_party', ['patient', 'clinic']);
        Constraint::in('appointments', 'continuity_match', ['own_pcp', 'care_team', 'other']);
        Constraint::in('appointments', 'check_in_method', ['front_desk', 'sms_keyword', 'link', 'kiosk']);
        Constraint::in('appointments', 'confirmation_method', ['staff', 'sms_reply', 'link', 'agent_call']);
        Constraint::check('appointments', 'times_in_order', 'ends_at > starts_at');
        Constraint::check('appointments', 'valid_buffers', 'buffer_before_minutes >= 0 AND buffer_after_minutes >= 0');
        Constraint::check('appointments', 'valid_slot', 'concurrency_slot BETWEEN 1 AND 10');
        Constraint::check('appointments', 'valid_risk_score', 'no_show_risk_score IS NULL OR no_show_risk_score BETWEEN 0 AND 1');
        Constraint::check('appointments', 'hold_has_deadline', "status NOT IN ('pending', 'requested') OR hold_expires_at IS NOT NULL");
        Constraint::check('appointments', 'staff_booking_has_user', "booked_by_type <> 'staff' OR booked_by_user_id IS NOT NULL");
        Constraint::check('appointments', 'agent_booking_has_conversation', "booked_by_type <> 'agent' OR agent_conversation_id IS NOT NULL");
        Constraint::check('appointments', 'approval_has_who_and_when', '(approved_at IS NULL) = (approved_by_user_id IS NULL)');
        Constraint::check('appointments', 'cancelled_has_time', "status <> 'cancelled' OR cancelled_at IS NOT NULL");
        Constraint::check('appointments', 'checked_in_has_time', "status <> 'checked_in' OR checked_in_at IS NOT NULL");
        Constraint::check('appointments', 'completed_has_time', "status <> 'completed' OR completed_at IS NOT NULL");
    }

    public function down(): void
    {
        Schema::dropIfExists('follow_up_outreach_attempts');
        Schema::dropIfExists('follow_up_requests');
        Schema::dropIfExists('waitlist_offers');
        Schema::dropIfExists('waitlist_entries');
        Schema::dropIfExists('appointment_stage_changes');
        Schema::dropIfExists('appointment_status_changes');
        Schema::dropIfExists('appointment_rule_overrides');
        Schema::dropIfExists('appointments');
        DB::statement('DROP FUNCTION IF EXISTS appointments_set_blocked_range()');
    }
};
