<?php

use App\Support\Database\Constraint;
use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The diagnoses a session addressed, in order (the diagnosis pointers of a superbill or a claim): A is the
 * first. Taken from the diagnoses current on the session's day, so a later change to the chart never rewrites
 * what a session was billed for. A clinical record like the diagnoses it points at.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointment_diagnoses', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            // the unique keys below start with it
            $table->tenantForeignId('appointment_id', 'appointments', 'cascade', index: false);
            $table->tenantForeignId('patient_diagnosis_id', 'patient_diagnoses');
            $table->unsignedBigInteger('specialty_id')->comment('copied by the database from the diagnosis (clinical_pkg.appointment_diagnoses_take_the_diagnosis): decides who may read it');
            $table->smallInteger('rank')->comment('1 = A, the first pointer; up to 4 on a superbill or claim line');
            $table->auditColumns();

            $table->unique(['organization_id', 'appointment_id', 'rank']);
            $table->unique(['organization_id', 'appointment_id', 'patient_diagnosis_id']);
            $table->foreign(['organization_id', 'specialty_id'])->references(['organization_id', 'specialty_id'])->on('organization_specialties')->restrictOnDelete();
            $table->index(['organization_id', 'specialty_id']);

            $table->comment('The diagnoses a session addressed, in order (diagnosis pointers A to D). Clinical: read by the specialty\'s clinicians.');
        });
        Constraint::check('appointment_diagnoses', 'valid_rank', 'rank BETWEEN 1 AND 4');

        // The diagnosis must belong to someone the session saw (its attendees: one for an individual session,
        // each person for a couple's), and the row reads like the diagnosis it points at.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION clinical_pkg.appointment_diagnoses_take_the_diagnosis() RETURNS trigger LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
            BEGIN
                SELECT diagnosis.specialty_id INTO NEW.specialty_id FROM patient_diagnoses diagnosis
                WHERE diagnosis.organization_id = NEW.organization_id AND diagnosis.id = NEW.patient_diagnosis_id
                  AND EXISTS (SELECT FROM appointment_attendees attendee WHERE attendee.organization_id = NEW.organization_id
                              AND attendee.appointment_id = NEW.appointment_id AND attendee.patient_id = diagnosis.patient_id);
                IF NEW.specialty_id IS NULL THEN
                    RAISE EXCEPTION 'That diagnosis belongs to someone this session did not see' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END $$
        SQL);
        DB::statement("COMMENT ON FUNCTION clinical_pkg.appointment_diagnoses_take_the_diagnosis IS 'Trigger: a session''s diagnosis must be one of a person it saw; the row takes that diagnosis''s specialty.'");
        DB::statement('CREATE TRIGGER appointment_diagnoses_take_the_diagnosis BEFORE INSERT OR UPDATE OF appointment_id, patient_diagnosis_id ON appointment_diagnoses FOR EACH ROW EXECUTE FUNCTION clinical_pkg.appointment_diagnoses_take_the_diagnosis()');

        RowLevelSecurity::clinical('appointment_diagnoses');
        Stamps::on('appointment_diagnoses');
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_diagnoses');
        DB::statement('DROP FUNCTION IF EXISTS clinical_pkg.appointment_diagnoses_take_the_diagnosis()');
    }
};
