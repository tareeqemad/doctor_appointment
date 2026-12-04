<?php

use App\Support\Database\Constraint;
use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Progress notes: one per visit, written by its provider in a format (SOAP, DAP, BIRP, narrative),
 * a draft until signed. A signed note never changes (a trigger refuses it, whoever asks); what comes
 * later is an addendum, dated and signed by whoever wrote it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('progress_notes', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->ulid('ulid')->unique();
            // the unique index below covers it
            $table->tenantForeignId('appointment_id', 'appointments', index: false);
            $table->tenantForeignId('patient_id', 'patients');
            $table->tenantForeignId('provider_id', 'providers');
            $table->unsignedBigInteger('specialty_id')->comment('its visit type\'s specialty, set by the database (clinical_pkg.clinical_records_take_the_specialty); decides who may read it');
            $table->string('format', 15)->comment('NoteFormat: soap | dap | birp | narrative');
            $table->text('content')->comment('encrypted JSON: section => text');
            $table->boolean('ai_drafted')->default(false)->comment('started from a model\'s draft of the provider\'s own summary (DraftNote), then reviewed');
            $table->timestampTz('signed_at')->nullable();
            $table->foreignId('signed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->auditColumns();

            // one note per visit
            $table->unique(['organization_id', 'appointment_id']);
            $table->index(['organization_id', 'patient_id', 'signed_at']);
            $table->foreign(['organization_id', 'specialty_id'])->references(['organization_id', 'specialty_id'])->on('organization_specialties')->restrictOnDelete();
            $table->index(['organization_id', 'specialty_id']);

            $table->comment('The clinical note of a visit, one per visit, encrypted. Final once signed.');
        });

        // The note is about its visit's patient, and follows the visit when charts are merged: the database
        // moves it (ON UPDATE CASCADE), so a merge needs no right to read the note.
        Schema::table('progress_notes', function (Blueprint $table) {
            $table->foreign(['organization_id', 'appointment_id', 'patient_id'], 'progress_notes_visit_agrees')
                ->references(['organization_id', 'id', 'patient_id'])->on('appointments')->restrictOnDelete()->cascadeOnUpdate()
                ->deferrable()->initiallyImmediate();
        });
        Constraint::in('progress_notes', 'format', ['soap', 'dap', 'birp', 'narrative']);
        Constraint::check('progress_notes', 'signed_by_someone', '(signed_at IS NULL) = (signed_by_user_id IS NULL)');

        // Signed is final: no change and no delete, for anyone (an addendum says what came later).
        // A merge of charts may still move it to the chart kept: only patient_id may change then.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION clinical_pkg.progress_notes_signed_is_final() RETURNS trigger LANGUAGE plpgsql SET search_path = public AS $$
            BEGIN
                IF OLD.signed_at IS NOT NULL THEN
                    IF TG_OP = 'DELETE' THEN
                        RAISE EXCEPTION 'A signed progress note cannot be deleted' USING ERRCODE = 'check_violation';
                    END IF;
                    IF (to_jsonb(NEW) - 'patient_id' - 'updated_at' - 'updated_by_user_id') <> (to_jsonb(OLD) - 'patient_id' - 'updated_at' - 'updated_by_user_id') THEN
                        RAISE EXCEPTION 'A signed progress note cannot be changed: add an addendum' USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                RETURN CASE WHEN TG_OP = 'DELETE' THEN OLD ELSE NEW END;
            END $$
            SQL);
        DB::statement("COMMENT ON FUNCTION clinical_pkg.progress_notes_signed_is_final IS 'Trigger: a signed progress note is final: it can only be corrected by an addendum, never changed or deleted.'");
        DB::statement('REVOKE TRUNCATE ON progress_notes FROM '.RowLevelSecurity::RUNTIME_ROLE);   // the trigger doesn't see a TRUNCATE
        DB::statement('CREATE TRIGGER progress_notes_signed_is_final BEFORE UPDATE OR DELETE ON progress_notes FOR EACH ROW EXECUTE FUNCTION clinical_pkg.progress_notes_signed_is_final()');

        // Who may read a clinical record: anyone in the clinic for most specialties; for a sensitive one
        // (behavioral health), only the clinic's providers who practise it. The policy of every clinical
        // table asks it once per query (a sub-select), not once per row: a chart, a search or a count over
        // years of records costs one look-up, however many rows it reads.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION clinical_pkg.visible_specialties() RETURNS bigint[]
            LANGUAGE sql STABLE SET search_path = public AS $$
                SELECT coalesce(array_agg(specialty.id), '{}') FROM specialties specialty
                WHERE NOT specialty.is_sensitive OR EXISTS (
                    SELECT FROM provider_specialties practised
                    JOIN providers provider ON provider.organization_id = practised.organization_id AND provider.id = practised.provider_id
                    WHERE practised.organization_id = core_pkg.current_organization_id() AND practised.specialty_id = specialty.id
                      AND provider.user_id = core_pkg.current_user_id() AND provider.is_active
                )
            $$
        SQL);
        DB::statement("COMMENT ON FUNCTION clinical_pkg.visible_specialties IS 'The specialties whose clinical records the acting user may read: every one that is not sensitive, and a sensitive one only for its active providers. Used by every clinical policy, once per query.'");

        // A clinical record takes its specialty from where it comes from: a note from its visit's type,
        // an addendum from its note. Whatever the code sends is replaced.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION clinical_pkg.clinical_records_take_the_specialty() RETURNS trigger LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
            BEGIN
                IF TG_TABLE_NAME = 'progress_notes' THEN
                    SELECT type.specialty_id INTO NEW.specialty_id FROM appointments visit
                    JOIN appointment_types type ON type.organization_id = visit.organization_id AND type.id = visit.appointment_type_id
                    WHERE visit.organization_id = NEW.organization_id AND visit.id = NEW.appointment_id;
                ELSE
                    SELECT note.specialty_id INTO NEW.specialty_id FROM progress_notes note
                    WHERE note.organization_id = NEW.organization_id AND note.id = NEW.progress_note_id;
                END IF;
                RETURN NEW;
            END $$
        SQL);
        DB::statement("COMMENT ON FUNCTION clinical_pkg.clinical_records_take_the_specialty IS 'Trigger: a clinical record takes its specialty from its visit type (a note) or its note (an addendum), never from the code.'");
        DB::statement('CREATE TRIGGER progress_notes_take_the_specialty BEFORE INSERT OR UPDATE OF appointment_id, specialty_id ON progress_notes FOR EACH ROW EXECUTE FUNCTION clinical_pkg.clinical_records_take_the_specialty()');

        // Who may read a note follows its visit type's specialty, so a visit with a note keeps a type of that specialty.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION clinical_pkg.appointments_keep_the_note_specialty() RETURNS trigger LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
            BEGIN
                IF EXISTS (
                    SELECT FROM progress_notes note JOIN appointment_types type ON type.organization_id = NEW.organization_id AND type.id = NEW.appointment_type_id
                    WHERE note.organization_id = NEW.organization_id AND note.appointment_id = NEW.id AND note.specialty_id <> type.specialty_id
                ) THEN
                    RAISE EXCEPTION 'This visit has a note: its type can only change to one of the same specialty' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END $$
        SQL);
        DB::statement("COMMENT ON FUNCTION clinical_pkg.appointments_keep_the_note_specialty IS 'Trigger: a visit with a note keeps a type of the note''s specialty, so who may read the note never changes by accident.'");
        DB::statement('CREATE TRIGGER appointments_keep_the_note_specialty AFTER UPDATE OF appointment_type_id ON appointments FOR EACH ROW EXECUTE FUNCTION clinical_pkg.appointments_keep_the_note_specialty()');

        RowLevelSecurity::clinical('progress_notes');
        Stamps::on('progress_notes');
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS clinical_pkg.visible_specialties() CASCADE');
        Schema::dropIfExists('progress_notes');
        DB::statement('DROP FUNCTION IF EXISTS clinical_pkg.progress_notes_signed_is_final()');
    }
};
