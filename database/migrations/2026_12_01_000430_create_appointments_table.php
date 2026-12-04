<?php

use App\Enums\AppointmentStatus;
use App\Support\Database\Constraint;
use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->ulid('ulid')->unique();
            // covered by (organization_id, patient_id, starts_at)
            $table->tenantForeignId('patient_id', 'patients', index: false);
            // covered by (organization_id, provider_id, starts_at)
            $table->tenantForeignId('provider_id', 'providers', index: false);
            // covered by (organization_id, location_id, starts_at)
            $table->tenantForeignId('location_id', 'locations', index: false);
            $table->tenantForeignId('appointment_type_id', 'appointment_types');
            $table->tenantForeignId('visit_reason_id', 'visit_reasons')->nullable();
            $table->tenantForeignId('rescheduled_from_appointment_id', 'appointments')->nullable();
            $table->tenantForeignId('appointment_series_id', 'appointment_series')->nullable();
            $table->unsignedBigInteger('patient_group_id')->nullable()->comment('a couple or family session (patient_id is then the group\'s main contact)');
            $table->string('status', 20);
            $table->string('visit_mode', 15)->default('in_person')->comment('in_person | telehealth');
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->smallInteger('buffer_before_minutes')->default(0)->comment('copied from the type at booking');
            $table->smallInteger('buffer_after_minutes')->default(0);
            $table->smallInteger('concurrency_slot')->default(1)->comment('1..max_concurrent of the block (at most 10)');
            $table->boolean('is_overbooked')->default(false);
            $table->boolean('is_new_patient')->default(false);
            $table->string('procedure_code', 10)->nullable()->comment('billed as: copied from the type at booking, the provider may change it (a shorter session)');
            $table->integer('fee_cents')->nullable()->comment('the fee for this session, US cents: copied from the type at booking');
            $table->string('continuity_match', 15)->nullable()->comment('own_pcp | care_team | other');
            $table->text('patient_note')->nullable()->comment('encrypted, patient\'s words');
            $table->string('booked_by_type', 15)->comment('staff | agent | patient_link | system (imports)');
            // FK added by the agent migration; the channel is on the conversation
            $table->unsignedBigInteger('agent_conversation_id')->nullable();
            $table->string('idempotency_key', 100)->nullable();
            $table->timestampTz('hold_expires_at')->nullable()->comment('pending only: when Pulse\'s hold on the time ends (a request\'s deadline is its task\'s due_at)');
            $table->timestampTz('approved_at')->nullable();
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('auto_approved_because', 20)->nullable()->comment('AutoApprovalReason: approved by the clinic\'s rules, not a person');
            $table->jsonb('approval_checks')->nullable()->comment('what the rules checked when it was booked: [{key, label, passed}] (DecideApproval)');
            $table->timestampTz('confirmed_at')->nullable();
            $table->string('confirmation_method', 15)->nullable()->comment('staff | sms_reply | link | agent_call');
            $table->timestampTz('checked_in_at')->nullable();
            $table->string('check_in_method', 15)->nullable()->comment('front_desk | sms_keyword | link | kiosk');
            $table->timestampTz('completed_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->string('cancelled_by_party', 10)->nullable()->comment('patient | clinic');
            $table->boolean('is_late_cancellation')->default(false)->comment('the patient cancelled inside the clinic\'s window, as it was then (not a move)');
            $table->foreignId('cancelled_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('cancellation_reason', 50)->nullable()->comment('code from constants: cancellation_reasons');
            $table->decimal('no_show_risk_score', 4, 3)->nullable();
            $table->integer('lock_version')->default(0);
            $table->auditColumns();
            $table->softDeletesTz();

            $table->unique(['organization_id', 'idempotency_key']);
            // lets other rows check they name the same patient
            $table->unique(['organization_id', 'id', 'patient_id']);
            $table->index(['organization_id', 'provider_id', 'starts_at']);
            $table->index(['organization_id', 'patient_id', 'starts_at']);
            // a session together's contact is always the group's main contact (and follows it if that changes)
            $table->foreign(['organization_id', 'patient_group_id', 'patient_id'], 'appointments_group_contact')
                ->references(['organization_id', 'id', 'primary_patient_id'])->on('patient_groups')
                ->cascadeOnUpdate()->deferrable()->initiallyImmediate();
            $table->index(['organization_id', 'location_id', 'starts_at']);

            $table->comment('A booked visit: who, with whom, where and when. Two visits never overlap for one provider and slot.');
        });

        // Who is in a session is kept by the database alone, whoever books or changes it (staff, Pulse, online,
        // an import), so it can't drift: a new session's people are its contact, or everyone in its couple or
        // family; their attendance follows the session's status on every change (held: attended; no-show:
        // absent; cancelled or expired: cancelled; otherwise expected); staff then mark one who didn't come.
        // A group's row is locked while its people or its sessions change, so a person added while a session
        // is booked is in it either way; a group no longer seen together can't be booked, and a session
        // doesn't move from one group to another.
        // written from the enums: AppointmentStatus::attendance() and ::blocking() are the one source
        $whenStatus = collect(AppointmentStatus::cases())->map(fn (AppointmentStatus $status) => "WHEN '{$status->value}' THEN '{$status->attendance()->value}'")->implode(' ');
        DB::statement("CREATE OR REPLACE FUNCTION scheduling_pkg.attendance_for(p_status varchar) RETURNS varchar LANGUAGE sql IMMUTABLE AS \$\$ SELECT CASE p_status {$whenStatus} END \$\$");
        DB::statement("COMMENT ON FUNCTION scheduling_pkg.attendance_for IS 'What an appointment status means for each attendee (came, no-show, cancelled), from AppointmentStatus.'");
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION scheduling_pkg.appointment_attendees_follow_the_session() RETURNS trigger LANGUAGE plpgsql SET search_path = public AS $$
            DECLARE ended date;
            BEGIN
                IF TG_OP = 'INSERT' THEN
                    IF NEW.patient_group_id IS NOT NULL THEN
                        SELECT ended_on INTO ended FROM patient_groups
                        WHERE organization_id = NEW.organization_id AND id = NEW.patient_group_id FOR SHARE;
                        IF ended IS NOT NULL THEN
                            RAISE EXCEPTION 'This couple or family is no longer seen together' USING ERRCODE = 'check_violation';
                        END IF;
                    END IF;
                    INSERT INTO appointment_attendees (organization_id, appointment_id, patient_id, attendance, created_by_user_id, created_at, updated_by_user_id, updated_at)
                    SELECT NEW.organization_id, NEW.id, people.patient_id, scheduling_pkg.attendance_for(NEW.status), NEW.created_by_user_id, now(), NEW.updated_by_user_id, now()
                    FROM (
                        SELECT NEW.patient_id AS patient_id WHERE NEW.patient_group_id IS NULL
                        UNION
                        SELECT m.patient_id FROM patient_group_members m
                        WHERE NEW.patient_group_id IS NOT NULL AND m.organization_id = NEW.organization_id AND m.patient_group_id = NEW.patient_group_id
                    ) people;
                    RETURN NULL;
                END IF;
                IF NEW.patient_group_id IS DISTINCT FROM OLD.patient_group_id THEN
                    RAISE EXCEPTION 'A session does not move between couples or families: book a new one' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.status IS DISTINCT FROM OLD.status THEN
                    UPDATE appointment_attendees SET attendance = scheduling_pkg.attendance_for(NEW.status), updated_by_user_id = NEW.updated_by_user_id
                    WHERE appointment_id = NEW.id;
                END IF;
                RETURN NULL;
            END $$
            SQL);
        DB::statement("COMMENT ON FUNCTION scheduling_pkg.appointment_attendees_follow_the_session IS 'Trigger: the people of a session follow it: added with its group, marked when its status changes.'");
        DB::statement('CREATE TRIGGER appointments_attendees AFTER INSERT OR UPDATE OF status, patient_group_id ON appointments FOR EACH ROW EXECUTE FUNCTION scheduling_pkg.appointment_attendees_follow_the_session()');

        // A session's type is for its people (TypeAudience): one person's session is of an individual type, a
        // couple's of a couple's type, a family's of a family's. A type or a group that has sessions keeps
        // what it is, so no session's type stops fitting it.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION scheduling_pkg.appointments_type_fits() RETURNS trigger LANGUAGE plpgsql SET search_path = public AS $$
            DECLARE type_for varchar; people varchar;
            BEGIN
                IF TG_TABLE_NAME = 'appointments' THEN
                    SELECT audience INTO type_for FROM appointment_types WHERE id = NEW.appointment_type_id;
                    SELECT COALESCE((SELECT kind FROM patient_groups WHERE id = NEW.patient_group_id), 'individual') INTO people;
                    IF type_for <> people THEN
                        RAISE EXCEPTION 'This visit type is for %, not for this session''s people', type_for USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;
                IF EXISTS (SELECT 1 FROM appointments a WHERE a.organization_id = NEW.organization_id
                           AND (CASE TG_TABLE_NAME WHEN 'appointment_types' THEN a.appointment_type_id ELSE a.patient_group_id END) = NEW.id) THEN
                    RAISE EXCEPTION 'It has sessions: who it is for stays as it is' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END $$
            SQL);
        DB::statement("COMMENT ON FUNCTION scheduling_pkg.appointments_type_fits IS 'Trigger: an appointment type fits its people: a group type needs a group of its kind, a single type one patient.'");
        DB::statement('CREATE TRIGGER appointments_type_fits BEFORE INSERT OR UPDATE OF appointment_type_id, patient_group_id ON appointments FOR EACH ROW EXECUTE FUNCTION scheduling_pkg.appointments_type_fits()');
        DB::statement('CREATE TRIGGER appointment_types_audience_stays BEFORE UPDATE OF audience ON appointment_types FOR EACH ROW WHEN (NEW.audience IS DISTINCT FROM OLD.audience) EXECUTE FUNCTION scheduling_pkg.appointments_type_fits()');
        DB::statement('CREATE TRIGGER patient_groups_kind_stays BEFORE UPDATE OF kind ON patient_groups FOR EACH ROW WHEN (NEW.kind IS DISTINCT FROM OLD.kind) EXECUTE FUNCTION scheduling_pkg.appointments_type_fits()');

        // A session is billed as its type says when it is booked, however it is booked (staff, Pulse, a
        // link, an import): what the booking leaves out comes from the type. Later changes are the provider's.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION scheduling_pkg.appointments_take_the_billing() RETURNS trigger LANGUAGE plpgsql SET search_path = public AS $$
            BEGIN
                SELECT coalesce(NEW.procedure_code, type.procedure_code), coalesce(NEW.fee_cents, type.fee_cents)
                  INTO NEW.procedure_code, NEW.fee_cents
                  FROM appointment_types type WHERE type.id = NEW.appointment_type_id;
                RETURN NEW;
            END $$
        SQL);
        DB::statement("COMMENT ON FUNCTION scheduling_pkg.appointments_take_the_billing IS 'Trigger: a new session takes its type''s procedure code and fee where the booking gives none.'");
        DB::statement('CREATE TRIGGER appointments_take_the_billing BEFORE INSERT ON appointments FOR EACH ROW EXECUTE FUNCTION scheduling_pkg.appointments_take_the_billing()');

        // Sessions together are few among many individual ones: only theirs are indexed.
        DB::statement('CREATE INDEX appointments_patient_group ON appointments (organization_id, patient_group_id, starts_at) WHERE patient_group_id IS NOT NULL');

        // The hold sweeper only looks at rows that still hold time.
        DB::statement("CREATE INDEX appointments_open_holds ON appointments (hold_expires_at) WHERE status = 'pending'");
        // The inbox's approvals: requested visits by time.
        DB::statement("CREATE INDEX appointments_requested ON appointments (organization_id, starts_at) WHERE status = 'requested'");

        /**
         * blocked_range = [starts_at - buffer_before, ends_at + buffer_after), a generated column: the
         * database computes it, so it can never disagree with the times. timestamptz ± interval is only
         * STABLE in general (days and months depend on the time zone); with whole minutes it is not, so the
         * wrapper may be declared IMMUTABLE, which a generated column requires.
         */
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION scheduling_pkg.blocked_range(p_starts_at timestamptz, p_ends_at timestamptz, p_before_minutes integer, p_after_minutes integer)
            RETURNS tstzrange LANGUAGE sql IMMUTABLE PARALLEL SAFE
            RETURN tstzrange(p_starts_at - make_interval(mins => p_before_minutes), p_ends_at + make_interval(mins => p_after_minutes), '[)')
        SQL);
        DB::statement("COMMENT ON FUNCTION scheduling_pkg.blocked_range IS 'The time a visit blocks: its times widened by the buffers before and after, in whole minutes. Feeds the generated column appointments.blocked_range.'");

        DB::statement(<<<'SQL'
            ALTER TABLE appointments ADD COLUMN blocked_range tstzrange NOT NULL
            GENERATED ALWAYS AS (scheduling_pkg.blocked_range(starts_at, ends_at, buffer_before_minutes, buffer_after_minutes)) STORED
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
        Constraint::check('appointments', 'valid_fee', 'fee_cents IS NULL OR fee_cents >= 0');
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

        // Facts stored next to each other must agree (no contradicting copies):
        //  - a rescheduled appointment replaces one of the same patient
        //  - the visit reason belongs to the booked appointment type
        //  - a follow-up is fulfilled by a visit of the same patient, with a reason of its type
        //  - a waiting patient moves up from one of their own appointments
        Constraint::agrees('appointments', ['rescheduled_from_appointment_id', 'patient_id'], 'appointments', ['id', 'patient_id']);
        Constraint::agrees('appointments', ['visit_reason_id', 'appointment_type_id'], 'visit_reasons', ['id', 'appointment_type_id']);

        RowLevelSecurity::enable('appointments');
        Stamps::on('appointments');
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS appointment_types_audience_stays ON appointment_types');
        DB::statement('DROP TRIGGER IF EXISTS patient_groups_kind_stays ON patient_groups');
        Schema::dropIfExists('appointments');
        DB::statement('DROP FUNCTION IF EXISTS scheduling_pkg.attendance_for(varchar)');
        DB::statement('DROP FUNCTION IF EXISTS scheduling_pkg.appointment_attendees_follow_the_session()');
        DB::statement('DROP FUNCTION IF EXISTS scheduling_pkg.appointments_type_fits()');
        DB::statement('DROP FUNCTION IF EXISTS scheduling_pkg.appointments_take_the_billing()');
        DB::statement('DROP FUNCTION IF EXISTS scheduling_pkg.blocked_range(timestamptz, timestamptz, integer, integer)');
    }
};
