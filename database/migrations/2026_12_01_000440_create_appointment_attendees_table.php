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
        // Who is in each session, and whether they came: the one record of who was seen and when. One row
        // for an individual session, one per person for a couple's or family's. appointments.patient_id is
        // only the session's contact (texted and billed); being seen is attendance, never patient_id.
        Schema::create('appointment_attendees', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            // the unique index below covers it
            $table->tenantForeignId('appointment_id', 'appointments', 'cascade', index: false);
            $table->tenantForeignId('patient_id', 'patients', index: false);
            $table->string('attendance', 10)->default('expected')->comment('Attendance: expected | attended | absent');
            $table->auditColumns();

            $table->unique(['organization_id', 'appointment_id', 'patient_id']);
            // a person's sessions, seen or ahead: person first (a person is one clinic's), covering the join
            $table->index(['patient_id', 'attendance', 'appointment_id']);
            // the clinic-safe foreign key to patients
            $table->index(['organization_id', 'patient_id']);

            $table->comment('The people in a session and whether each came; follows the session and its group.');
        });
        Constraint::in('appointment_attendees', 'attendance', ['expected', 'attended', 'absent', 'cancelled']);
        $ahead = collect(AppointmentStatus::blocking())->map(fn (AppointmentStatus $status) => "'{$status->value}'")->implode(', ');

        // Someone who joins a couple or family is expected at its sessions still ahead.
        DB::statement(<<<SQL
            CREATE OR REPLACE FUNCTION scheduling_pkg.appointment_attendees_follow_the_group() RETURNS trigger LANGUAGE plpgsql SET search_path = public AS \$\$
            BEGIN
                PERFORM 1 FROM patient_groups WHERE organization_id = NEW.organization_id AND id = NEW.patient_group_id FOR UPDATE;
                INSERT INTO appointment_attendees (organization_id, appointment_id, patient_id, attendance, created_by_user_id, created_at, updated_by_user_id, updated_at)
                SELECT a.organization_id, a.id, NEW.patient_id, 'expected', NEW.created_by_user_id, now(), NEW.created_by_user_id, now()
                FROM appointments a
                WHERE a.organization_id = NEW.organization_id AND a.patient_group_id = NEW.patient_group_id
                  AND a.status IN ({$ahead}) AND a.starts_at >= now()
                ON CONFLICT DO NOTHING;
                RETURN NULL;
            END \$\$
            SQL);
        DB::statement("COMMENT ON FUNCTION scheduling_pkg.appointment_attendees_follow_the_group IS 'Trigger: someone joining a group joins its upcoming sessions.'");
        DB::statement('CREATE TRIGGER patient_group_members_attendees AFTER INSERT ON patient_group_members FOR EACH ROW EXECUTE FUNCTION scheduling_pkg.appointment_attendees_follow_the_group()');

        // Whoever writes them, a session's people are right, checked at commit (a merge of charts moves a
        // session, its people and memberships in one go): an individual session's one person is its contact;
        // a session together's are people of its group; and no one leaves a group while in its sessions.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION scheduling_pkg.appointment_attendees_belong() RETURNS trigger LANGUAGE plpgsql SET search_path = public AS $$
            DECLARE session appointments%ROWTYPE; person appointment_attendees%ROWTYPE;
            BEGIN
                IF TG_TABLE_NAME = 'patient_group_members' THEN
                    IF EXISTS (SELECT 1 FROM appointment_attendees p JOIN appointments a ON a.id = p.appointment_id
                               WHERE a.organization_id = OLD.organization_id AND a.patient_group_id = OLD.patient_group_id AND p.patient_id = OLD.patient_id
                                 AND NOT EXISTS (SELECT 1 FROM patient_group_members m WHERE m.patient_group_id = OLD.patient_group_id AND m.patient_id = OLD.patient_id)) THEN
                        RAISE EXCEPTION 'They are in this group''s sessions: they stay in the group' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NULL;
                END IF;
                -- checked as things stand at commit (the row may have moved or gone since, as in a merge)
                SELECT * INTO person FROM appointment_attendees WHERE id = NEW.id;
                IF NOT FOUND THEN
                    RETURN NULL;
                END IF;
                SELECT * INTO session FROM appointments WHERE id = person.appointment_id;
                IF session.patient_group_id IS NULL AND person.patient_id <> session.patient_id THEN
                    RAISE EXCEPTION 'An individual session''s person is its contact' USING ERRCODE = 'check_violation';
                END IF;
                IF session.patient_group_id IS NOT NULL AND NOT EXISTS (
                    SELECT 1 FROM patient_group_members m WHERE m.patient_group_id = session.patient_group_id AND m.patient_id = person.patient_id) THEN
                    RAISE EXCEPTION 'Only people of its couple or family are in a session together' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NULL;
            END $$
            SQL);
        DB::statement("COMMENT ON FUNCTION scheduling_pkg.appointment_attendees_belong IS 'Trigger: an attendee belongs to the session: its patient, or a member of its group.'");
        DB::statement('CREATE CONSTRAINT TRIGGER appointment_attendees_belong AFTER INSERT OR UPDATE OF appointment_id, patient_id ON appointment_attendees DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION scheduling_pkg.appointment_attendees_belong()');
        DB::statement('CREATE CONSTRAINT TRIGGER patient_group_members_stay AFTER DELETE ON patient_group_members DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION scheduling_pkg.appointment_attendees_belong()');

        RowLevelSecurity::enable('appointment_attendees');
        Stamps::on('appointment_attendees');
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS patient_group_members_attendees ON patient_group_members');
        DB::statement('DROP TRIGGER IF EXISTS patient_group_members_stay ON patient_group_members');
        Schema::dropIfExists('appointment_attendees');
        DB::statement('DROP FUNCTION IF EXISTS scheduling_pkg.appointment_attendees_follow_the_group()');
        DB::statement('DROP FUNCTION IF EXISTS scheduling_pkg.appointment_attendees_belong()');
    }
};
