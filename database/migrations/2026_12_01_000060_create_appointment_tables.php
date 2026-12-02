<?php

use App\Enums\AppointmentStatus;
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
        // Recurring visits (weekly therapy, a course of treatment): the pattern they were booked with.
        // Each visit is still its own appointments row; the series only groups them.
        Schema::create('appointment_series', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->ulid('ulid')->unique();
            $table->tenantForeignId('patient_id', 'patients');
            $table->tenantForeignId('provider_id', 'providers');
            $table->smallInteger('repeat_every_weeks');              // 1 = weekly, 2 = every other week …
            $table->smallInteger('planned_visits');                  // how many were asked for (some dates may have been taken)
            $table->timestampTz('ended_at')->nullable();             // stopped: the later visits were cancelled
            $table->auditColumns();
        });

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
            $table->tenantForeignId('appointment_series_id', 'appointment_series')->nullable();
            $table->unsignedBigInteger('client_group_id')->nullable();           // a couple or family session (patient_id is then the group's main contact)
            $table->string('status', 20);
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
            $table->unsignedBigInteger('agent_conversation_id')->nullable();         // FK added by the agent migration; the channel is on the conversation
            $table->string('idempotency_key', 100)->nullable();
            $table->timestampTz('hold_expires_at')->nullable();         // pending only: when Pulse's hold on the time ends (a request's deadline is its task's due_at)
            $table->timestampTz('approved_at')->nullable();
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('auto_approved_because', 20)->nullable();   // AutoApprovalReason: approved by the clinic's rules, not a person
            $table->jsonb('approval_checks')->nullable();                // what the rules checked when it was booked: [{key, label, passed}] (DecideApproval)
            $table->timestampTz('confirmed_at')->nullable();
            $table->string('confirmation_method', 15)->nullable();      // staff | sms_reply | link | agent_call
            $table->timestampTz('checked_in_at')->nullable();
            $table->string('check_in_method', 15)->nullable();          // front_desk | sms_keyword | link | kiosk
            $table->timestampTz('completed_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->string('cancelled_by_party', 10)->nullable();       // patient | clinic
            $table->boolean('is_late_cancellation')->default(false);     // the patient cancelled inside the clinic's window, as it was then (not a move)
            $table->foreignId('cancelled_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('cancellation_reason', 50)->nullable();      // code from constants: cancellation_reasons
            $table->decimal('no_show_risk_score', 4, 3)->nullable();
            $table->integer('lock_version')->default(0);
            $table->auditColumns();
            $table->softDeletesTz();

            $table->unique(['organization_id', 'idempotency_key']);
            $table->unique(['organization_id', 'id', 'patient_id']);     // lets other rows check they name the same patient
            $table->index(['organization_id', 'provider_id', 'starts_at']);
            $table->index(['organization_id', 'patient_id', 'starts_at']);
            // a session together's contact is always the group's main contact (and follows it if that changes)
            $table->foreign(['organization_id', 'client_group_id', 'patient_id'], 'appointments_group_contact')
                ->references(['organization_id', 'id', 'primary_patient_id'])->on('client_groups')
                ->cascadeOnUpdate()->deferrable()->initiallyImmediate();
            $table->index(['organization_id', 'location_id', 'starts_at']);
        });

        // Who is in each session, and whether they came: the one record of who was seen and when. One row
        // for an individual session, one per person for a couple's or family's. appointments.patient_id is
        // only the session's contact (texted and billed); being seen is attendance, never patient_id.
        Schema::create('appointment_attendees', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('appointment_id', 'appointments', 'cascade', index: false);   // the unique index below covers it
            $table->tenantForeignId('patient_id', 'patients', index: false);
            $table->string('attendance', 10)->default('expected');              // Attendance: expected | attended | absent
            $table->auditColumns();

            $table->unique(['organization_id', 'appointment_id', 'patient_id']);
            // a person's sessions, seen or ahead: person first (a person is one clinic's), covering the join
            $table->index(['patient_id', 'attendance', 'appointment_id']);
            $table->index(['organization_id', 'patient_id']);                    // the clinic-safe foreign key to patients
        });
        Constraint::in('appointment_attendees', 'attendance', ['expected', 'attended', 'absent', 'cancelled']);

        // Who is in a session is kept by the database alone, whoever books or changes it (staff, Pulse, online,
        // an import), so it can't drift: a new session's people are its contact, or everyone in its couple or
        // family; their attendance follows the session's status on every change (held: attended; no-show:
        // absent; cancelled or expired: cancelled; otherwise expected); staff then mark one who didn't come.
        // A group's row is locked while its people or its sessions change, so a person added while a session
        // is booked is in it either way; a group no longer seen together can't be booked, and a session
        // doesn't move from one group to another.
        // written from the enums: AppointmentStatus::attendance() and ::blocking() are the one source
        $whenStatus = collect(AppointmentStatus::cases())->map(fn (AppointmentStatus $status) => "WHEN '{$status->value}' THEN '{$status->attendance()->value}'")->implode(' ');
        DB::statement("CREATE OR REPLACE FUNCTION attendance_for(status varchar) RETURNS varchar LANGUAGE sql IMMUTABLE AS \$\$ SELECT CASE status {$whenStatus} END \$\$");
        $ahead = collect(AppointmentStatus::blocking())->map(fn (AppointmentStatus $status) => "'{$status->value}'")->implode(', ');
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION appointment_attendees_follow_the_session() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE ended date;
            BEGIN
                IF TG_OP = 'INSERT' THEN
                    IF NEW.client_group_id IS NOT NULL THEN
                        SELECT ended_on INTO ended FROM client_groups
                        WHERE organization_id = NEW.organization_id AND id = NEW.client_group_id FOR SHARE;
                        IF ended IS NOT NULL THEN
                            RAISE EXCEPTION 'This couple or family is no longer seen together';
                        END IF;
                    END IF;
                    INSERT INTO appointment_attendees (organization_id, appointment_id, patient_id, attendance, created_by_user_id, created_at, updated_by_user_id, updated_at)
                    SELECT NEW.organization_id, NEW.id, people.patient_id, attendance_for(NEW.status), NEW.created_by_user_id, now(), NEW.updated_by_user_id, now()
                    FROM (
                        SELECT NEW.patient_id AS patient_id WHERE NEW.client_group_id IS NULL
                        UNION
                        SELECT m.patient_id FROM client_group_members m
                        WHERE NEW.client_group_id IS NOT NULL AND m.organization_id = NEW.organization_id AND m.client_group_id = NEW.client_group_id
                    ) people;
                    RETURN NULL;
                END IF;
                IF NEW.client_group_id IS DISTINCT FROM OLD.client_group_id THEN
                    RAISE EXCEPTION 'A session does not move between couples or families: book a new one';
                END IF;
                IF NEW.status IS DISTINCT FROM OLD.status THEN
                    UPDATE appointment_attendees SET attendance = attendance_for(NEW.status), updated_by_user_id = NEW.updated_by_user_id
                    WHERE appointment_id = NEW.id;
                END IF;
                RETURN NULL;
            END $$
            SQL);
        DB::statement('CREATE TRIGGER appointments_attendees AFTER INSERT OR UPDATE OF status, client_group_id ON appointments FOR EACH ROW EXECUTE FUNCTION appointment_attendees_follow_the_session()');

        // Someone who joins a couple or family is expected at its sessions still ahead.
        DB::statement(<<<SQL
            CREATE OR REPLACE FUNCTION appointment_attendees_follow_the_group() RETURNS trigger LANGUAGE plpgsql AS \$\$
            BEGIN
                PERFORM 1 FROM client_groups WHERE organization_id = NEW.organization_id AND id = NEW.client_group_id FOR UPDATE;
                INSERT INTO appointment_attendees (organization_id, appointment_id, patient_id, attendance, created_by_user_id, created_at, updated_by_user_id, updated_at)
                SELECT a.organization_id, a.id, NEW.patient_id, 'expected', NEW.created_by_user_id, now(), NEW.created_by_user_id, now()
                FROM appointments a
                WHERE a.organization_id = NEW.organization_id AND a.client_group_id = NEW.client_group_id
                  AND a.status IN ({$ahead}) AND a.starts_at >= now()
                ON CONFLICT DO NOTHING;
                RETURN NULL;
            END \$\$
            SQL);
        DB::statement('CREATE TRIGGER client_group_members_attendees AFTER INSERT ON client_group_members FOR EACH ROW EXECUTE FUNCTION appointment_attendees_follow_the_group()');

        // Whoever writes them, a session's people are right, checked at commit (a merge of charts moves a
        // session, its people and memberships in one go): an individual session's one person is its contact;
        // a session together's are people of its group; and no one leaves a group while in its sessions.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION appointment_attendees_belong() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE session appointments%ROWTYPE; person appointment_attendees%ROWTYPE;
            BEGIN
                IF TG_TABLE_NAME = 'client_group_members' THEN
                    IF EXISTS (SELECT 1 FROM appointment_attendees p JOIN appointments a ON a.id = p.appointment_id
                               WHERE a.organization_id = OLD.organization_id AND a.client_group_id = OLD.client_group_id AND p.patient_id = OLD.patient_id
                                 AND NOT EXISTS (SELECT 1 FROM client_group_members m WHERE m.client_group_id = OLD.client_group_id AND m.patient_id = OLD.patient_id)) THEN
                        RAISE EXCEPTION 'They are in this group''s sessions: they stay in the group';
                    END IF;
                    RETURN NULL;
                END IF;
                -- checked as things stand at commit (the row may have moved or gone since, as in a merge)
                SELECT * INTO person FROM appointment_attendees WHERE id = NEW.id;
                IF NOT FOUND THEN
                    RETURN NULL;
                END IF;
                SELECT * INTO session FROM appointments WHERE id = person.appointment_id;
                IF session.client_group_id IS NULL AND person.patient_id <> session.patient_id THEN
                    RAISE EXCEPTION 'An individual session''s person is its contact';
                END IF;
                IF session.client_group_id IS NOT NULL AND NOT EXISTS (
                    SELECT 1 FROM client_group_members m WHERE m.client_group_id = session.client_group_id AND m.patient_id = person.patient_id) THEN
                    RAISE EXCEPTION 'Only people of its couple or family are in a session together';
                END IF;
                RETURN NULL;
            END $$
            SQL);
        DB::statement('CREATE CONSTRAINT TRIGGER appointment_attendees_belong AFTER INSERT OR UPDATE OF appointment_id, patient_id ON appointment_attendees DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION appointment_attendees_belong()');
        DB::statement('CREATE CONSTRAINT TRIGGER client_group_members_stay AFTER DELETE ON client_group_members DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION appointment_attendees_belong()');

        // A session's type is for its people (TypeAudience): one person's session is of an individual type, a
        // couple's of a couple's type, a family's of a family's. A type or a group that has sessions keeps
        // what it is, so no session's type stops fitting it.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION appointments_type_fits() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE type_for varchar; people varchar;
            BEGIN
                IF TG_TABLE_NAME = 'appointments' THEN
                    SELECT audience INTO type_for FROM appointment_types WHERE id = NEW.appointment_type_id;
                    SELECT COALESCE((SELECT kind FROM client_groups WHERE id = NEW.client_group_id), 'individual') INTO people;
                    IF type_for <> people THEN
                        RAISE EXCEPTION 'This visit type is for %, not for this session''s people', type_for USING ERRCODE = '23514';
                    END IF;
                    RETURN NEW;
                END IF;
                IF EXISTS (SELECT 1 FROM appointments a WHERE a.organization_id = NEW.organization_id
                           AND (CASE TG_TABLE_NAME WHEN 'appointment_types' THEN a.appointment_type_id ELSE a.client_group_id END) = NEW.id) THEN
                    RAISE EXCEPTION 'It has sessions: who it is for stays as it is' USING ERRCODE = '23514';
                END IF;
                RETURN NEW;
            END $$
            SQL);
        DB::statement('CREATE TRIGGER appointments_type_fits BEFORE INSERT OR UPDATE OF appointment_type_id, client_group_id ON appointments FOR EACH ROW EXECUTE FUNCTION appointments_type_fits()');
        DB::statement('CREATE TRIGGER appointment_types_audience_stays BEFORE UPDATE OF audience ON appointment_types FOR EACH ROW WHEN (NEW.audience IS DISTINCT FROM OLD.audience) EXECUTE FUNCTION appointments_type_fits()');
        DB::statement('CREATE TRIGGER client_groups_kind_stays BEFORE UPDATE OF kind ON client_groups FOR EACH ROW WHEN (NEW.kind IS DISTINCT FROM OLD.kind) EXECUTE FUNCTION appointments_type_fits()');

        // Sessions together are few among many individual ones: only theirs are indexed.
        DB::statement('CREATE INDEX appointments_client_group ON appointments (organization_id, client_group_id, starts_at) WHERE client_group_id IS NOT NULL');

        // The hold sweeper only looks at rows that still hold time.
        DB::statement("CREATE INDEX appointments_open_holds ON appointments (hold_expires_at) WHERE status = 'pending'");
        // The inbox's approvals: requested visits by time.
        DB::statement("CREATE INDEX appointments_requested ON appointments (organization_id, starts_at) WHERE status = 'requested'");

        $this->protectAppointmentTime();

        Schema::create('appointment_rule_overrides', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('appointment_id', 'appointments', 'cascade');
            $table->string('rule_code', 40);                         // block_type | max_per_period | min_notice | overbook | payer_not_accepted
            $table->tenantForeignId('scheduling_rule_id', 'scheduling_rules')->nullable();
            $table->string('override_reason', 255);
            $table->auditColumns();
        });

        // The visit flow, step by step. The latest row is the current stage; created_at is when it moved.
        Schema::create('appointment_stage_changes', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('appointment_id', 'appointments');
            $table->tenantForeignId('from_visit_stage_id', 'visit_stages')->nullable();
            $table->tenantForeignId('to_visit_stage_id', 'visit_stages');
            $table->auditColumns();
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
            $table->auditColumns();

            $table->index(['organization_id', 'status', 'appointment_type_id']);
        });

        Schema::create('waitlist_offers', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('waitlist_entry_id', 'waitlist_entries', 'cascade');
            $table->tenantForeignId('provider_id', 'providers');
            $table->timestampTz('starts_at');
            $table->string('channel', 10);
            $table->timestampTz('expires_at');
            $table->timestampTz('responded_at')->nullable();
            $table->string('response', 10)->nullable();              // accepted | declined | expired
            $table->tenantForeignId('appointment_id', 'appointments')->nullable();
            $table->auditColumns();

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
            $table->auditColumns();

            $table->index(['organization_id', 'status', 'due_on']);
        });

        Schema::create('follow_up_outreach_attempts', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('follow_up_request_id', 'follow_up_requests', 'cascade');
            $table->string('channel', 10);
            $table->string('outcome', 20);                           // reached | no_answer | left_message | declined | booked
            $table->string('attempted_by_type', 15);                 // staff | agent | system
            $table->unsignedBigInteger('agent_conversation_id')->nullable();        // FK added by the agent migration
            $table->unsignedBigInteger('patient_message_id')->nullable();           // FK added by the links migration
            $table->auditColumns();

            $table->index(['organization_id', 'patient_message_id']);
        });

        // Facts stored next to each other must agree (no contradicting copies):
        //  - a rescheduled appointment replaces one of the same patient
        //  - the visit reason belongs to the booked appointment type
        //  - a follow-up is fulfilled by a visit of the same patient, with a reason of its type
        //  - a waiting patient moves up from one of their own appointments
        $this->sameAs('appointments', ['rescheduled_from_appointment_id', 'patient_id'], 'appointments', ['id', 'patient_id']);
        $this->sameAs('appointments', ['visit_reason_id', 'appointment_type_id'], 'visit_reasons', ['id', 'appointment_type_id']);
        $this->sameAs('follow_up_requests', ['appointment_id', 'patient_id'], 'appointments', ['id', 'patient_id']);
        $this->sameAs('follow_up_requests', ['visit_reason_id', 'appointment_type_id'], 'visit_reasons', ['id', 'appointment_type_id']);
        $this->sameAs('waitlist_entries', ['current_appointment_id', 'patient_id'], 'appointments', ['id', 'patient_id']);

        Constraint::in('appointment_rule_overrides', 'rule_code', ['block_type', 'max_per_period', 'min_notice', 'overbook', 'payer_not_accepted']);
        Constraint::check('appointment_rule_overrides', 'rule_names_its_code', "scheduling_rule_id IS NULL OR rule_code = 'max_per_period'");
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
     * blocked_range = [starts_at - buffer_before, ends_at + buffer_after), a generated column: the
     * database computes it, so it can never disagree with the times. timestamptz ± interval is only
     * STABLE in general (days and months depend on the time zone); with whole minutes it is not, so the
     * wrapper may be declared IMMUTABLE, which a generated column requires.
     */
    private function protectAppointmentTime(): void
    {
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION appointment_blocked_range(starts_at timestamptz, ends_at timestamptz, before_minutes integer, after_minutes integer)
            RETURNS tstzrange LANGUAGE sql IMMUTABLE PARALLEL SAFE
            RETURN tstzrange(starts_at - make_interval(mins => before_minutes), ends_at + make_interval(mins => after_minutes), '[)')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE appointments ADD COLUMN blocked_range tstzrange NOT NULL
            GENERATED ALWAYS AS (appointment_blocked_range(starts_at, ends_at, buffer_before_minutes, buffer_after_minutes)) STORED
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

        Constraint::check('appointment_series', 'valid_pattern', 'repeat_every_weeks BETWEEN 1 AND 4 AND planned_visits BETWEEN 2 AND 52');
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
        // a hold (pending) always ends (an expired one keeps when); a request's deadline is its task's due time
        Constraint::check('appointments', 'hold_has_deadline', "status <> 'pending' OR hold_expires_at IS NOT NULL");
        Constraint::check('appointments', 'staff_booking_has_user', "booked_by_type <> 'staff' OR created_by_user_id IS NOT NULL");
        Constraint::check('appointments', 'agent_booking_has_conversation', "booked_by_type <> 'agent' OR agent_conversation_id IS NOT NULL");
        // approved by a person or by the clinic's rules (never both), and only then with a time
        Constraint::check('appointments', 'approval_has_who_and_when', '(approved_at IS NULL) = (approved_by_user_id IS NULL AND auto_approved_because IS NULL)');
        Constraint::check('appointments', 'approved_by_one', 'approved_by_user_id IS NULL OR auto_approved_because IS NULL');
        Constraint::in('appointments', 'auto_approved_because', ['returning_patient', 'no_answer_in_time']);
        Constraint::check('appointments', 'cancelled_has_time', "status <> 'cancelled' OR cancelled_at IS NOT NULL");
        Constraint::check('appointments', 'late_only_when_cancelled', "NOT is_late_cancellation OR (status = 'cancelled' AND cancelled_by_party = 'patient')");
        Constraint::check('appointments', 'checked_in_has_time', "status <> 'checked_in' OR checked_in_at IS NOT NULL");
        Constraint::check('appointments', 'completed_has_time', "status <> 'completed' OR completed_at IS NOT NULL");
    }

    /**
     * Composite foreign key that makes two columns agree with the row they point at.
     *
     * @param  list<string>  $columns
     * @param  list<string>  $references
     */
    private function sameAs(string $table, array $columns, string $on, array $references): void
    {
        Schema::table($table, function (Blueprint $blueprint) use ($table, $columns, $on, $references) {
            $foreign = $blueprint->foreign(['organization_id', ...$columns], $table.'_'.$columns[0].'_agrees')
                ->references(['organization_id', ...$references])->on($on)->restrictOnDelete();
            // "the same patient" holds again once a merge (MergePatients) has moved every row; checked at commit then
            if (in_array('patient_id', $columns, true)) {
                $foreign->deferrable()->initiallyImmediate();
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('follow_up_outreach_attempts');
        Schema::dropIfExists('follow_up_requests');
        Schema::dropIfExists('waitlist_offers');
        Schema::dropIfExists('waitlist_entries');
        Schema::dropIfExists('appointment_stage_changes');
        Schema::dropIfExists('appointment_rule_overrides');
        Schema::dropIfExists('appointment_attendees');
        DB::statement('DROP FUNCTION IF EXISTS appointment_attendees_follow_the_session() CASCADE');
        DB::statement('DROP FUNCTION IF EXISTS appointment_attendees_follow_the_group() CASCADE');
        DB::statement('DROP FUNCTION IF EXISTS appointment_attendees_belong() CASCADE');
        DB::statement('DROP FUNCTION IF EXISTS appointments_type_fits() CASCADE');
        DB::statement('DROP FUNCTION IF EXISTS attendance_for(varchar)');
        Schema::dropIfExists('appointments');
        Schema::dropIfExists('appointment_series');
        DB::statement('DROP FUNCTION IF EXISTS appointment_blocked_range(timestamptz, timestamptz, integer, integer)');
    }
};
