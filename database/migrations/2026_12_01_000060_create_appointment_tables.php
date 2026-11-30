<?php

use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Enums\BookedVia;
use App\Enums\CancellationParty;
use App\Enums\Channel;
use App\Enums\CheckInMethod;
use App\Enums\ConfirmationMethod;
use App\Enums\ContinuityMatch;
use App\Enums\FollowUpSource;
use App\Enums\FollowUpStatus;
use App\Enums\OfferResponse;
use App\Enums\OutreachOutcome;
use App\Enums\OverriddenRule;
use App\Enums\Urgency;
use App\Enums\VisitMode;
use App\Enums\WaitlistStatus;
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
            $table->tenantForeignId('patient_id', 'patients');
            $table->tenantForeignId('provider_id', 'providers');
            $table->tenantForeignId('location_id', 'locations');
            $table->tenantForeignId('appointment_type_id', 'appointment_types');
            $table->tenantForeignId('visit_reason_id', 'visit_reasons')->nullable();
            $table->tenantForeignId('rescheduled_from_appointment_id', 'appointments')->nullable();
            $table->string('status', 20);
            $table->tenantForeignId('queue_stage_id', 'queue_stages')->nullable();
            $table->string('visit_mode', 15)->default('in_person');
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->smallInteger('buffer_before_minutes')->default(0);  // copied from the type at booking
            $table->smallInteger('buffer_after_minutes')->default(0);
            $table->smallInteger('concurrency_slot')->default(1);       // 1..max_concurrent of the block
            $table->boolean('is_overbooked')->default(false);
            $table->boolean('is_new_patient')->default(false);
            $table->string('continuity_match', 15)->nullable();         // own_pcp | care_team | other
            $table->text('patient_note')->nullable();                   // encrypted, patient's words
            $table->string('booked_via', 15);                           // staff | agent_voice | agent_sms | agent_web | patient_link | import
            $table->foreignId('booked_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('agent_conversation_id')->nullable();         // FK added by the agent migration
            $table->string('idempotency_key', 100)->nullable();
            $table->integer('scheduling_rules_version')->nullable();
            $table->timestampTz('hold_expires_at')->nullable();
            $table->timestampTz('approved_at')->nullable();
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('confirmed_at')->nullable();
            $table->string('confirmed_via', 15)->nullable();
            $table->timestampTz('checked_in_at')->nullable();
            $table->string('checked_in_via', 15)->nullable();           // front_desk | sms_keyword | link | kiosk
            $table->timestampTz('roomed_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampTz('checked_out_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->string('cancelled_by_party', 10)->nullable();       // patient | clinic
            $table->foreignId('cancelled_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('cancellation_reason', 255)->nullable();
            $table->decimal('no_show_risk_score', 4, 3)->nullable();
            $table->boolean('has_rule_override')->default(false);
            $table->integer('lock_version')->default(0);
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->unique(['organization_id', 'idempotency_key']);
            $table->index(['organization_id', 'provider_id', 'starts_at']);
            $table->index(['organization_id', 'patient_id', 'starts_at']);
            $table->index(['organization_id', 'location_id', 'starts_at']);
            $table->index(['status', 'hold_expires_at']);
        });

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
            $table->string('changed_via', 15);                       // staff | agent | patient_link | system
            $table->foreignId('changed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('reason', 255)->nullable();
            $table->timestampTz('changed_at');
            $table->timestampsTz();
        });

        Schema::create('appointment_stage_changes', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('appointment_id', 'appointments');
            $table->tenantForeignId('from_queue_stage_id', 'queue_stages')->nullable();
            $table->tenantForeignId('to_queue_stage_id', 'queue_stages');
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
            $table->smallInteger('priority')->default(0);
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
            $table->string('priority', 10)->default('routine');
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
            $table->string('attempted_via', 10);                     // staff | agent | system
            $table->foreignId('attempted_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('agent_conversation_id')->nullable();        // FK added by the agent migration
            $table->unsignedBigInteger('patient_message_id')->nullable();           // FK added by the links migration
            $table->timestampTz('attempted_at');
            $table->timestampsTz();

            $table->index(['organization_id', 'patient_message_id']);
        });

        Constraint::enum('appointment_rule_overrides', 'rule_code', OverriddenRule::class);
        Constraint::enum('appointment_status_changes', 'from_status', AppointmentStatus::class);
        Constraint::enum('appointment_status_changes', 'to_status', AppointmentStatus::class);
        Constraint::enum('appointment_status_changes', 'changed_via', Actor::class);
        Constraint::enum('waitlist_entries', 'status', WaitlistStatus::class);
        Constraint::check('waitlist_entries', 'dates_in_order', 'latest_on IS NULL OR latest_on >= earliest_on');
        Constraint::check('waitlist_entries', 'times_in_order', 'preferred_end_time IS NULL OR preferred_start_time IS NULL OR preferred_end_time > preferred_start_time');
        Constraint::enum('waitlist_offers', 'channel', Channel::class);
        Constraint::enum('waitlist_offers', 'response', OfferResponse::class);
        Constraint::enum('follow_up_requests', 'source', FollowUpSource::class);
        Constraint::enum('follow_up_requests', 'priority', Urgency::class);
        Constraint::enum('follow_up_requests', 'status', FollowUpStatus::class);
        Constraint::check('follow_up_requests', 'window_in_order', 'window_ends_on >= window_starts_on');
        Constraint::check('follow_up_requests', 'scheduled_has_appointment', "status NOT IN ('scheduled', 'completed') OR appointment_id IS NOT NULL");
        Constraint::enum('follow_up_outreach_attempts', 'channel', Channel::class);
        Constraint::enum('follow_up_outreach_attempts', 'outcome', OutreachOutcome::class);
        Constraint::enum('follow_up_outreach_attempts', 'attempted_via', Actor::class);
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
            BEFORE INSERT OR UPDATE OF starts_at, ends_at, buffer_before_minutes, buffer_after_minutes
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

        Constraint::enum('appointments', 'status', AppointmentStatus::class);
        Constraint::enum('appointments', 'visit_mode', VisitMode::class);
        Constraint::enum('appointments', 'booked_via', BookedVia::class);
        Constraint::enum('appointments', 'cancelled_by_party', CancellationParty::class);
        Constraint::enum('appointments', 'continuity_match', ContinuityMatch::class);
        Constraint::enum('appointments', 'checked_in_via', CheckInMethod::class);
        Constraint::enum('appointments', 'confirmed_via', ConfirmationMethod::class);
        Constraint::check('appointments', 'times_in_order', 'ends_at > starts_at');
        Constraint::check('appointments', 'pending_has_hold', "status <> 'pending' OR hold_expires_at IS NOT NULL");
        Constraint::check('appointments', 'cancelled_has_time', "status <> 'cancelled' OR cancelled_at IS NOT NULL");
        Constraint::check('appointments', 'checked_in_has_time', "status <> 'checked_in' OR checked_in_at IS NOT NULL");
        Constraint::check('appointments', 'valid_buffers', 'buffer_before_minutes >= 0 AND buffer_after_minutes >= 0 AND concurrency_slot >= 1');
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
