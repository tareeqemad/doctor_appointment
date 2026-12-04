<?php

use App\Support\Database\Constraint;
use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A client's diagnoses: what a clinician diagnosed (ICD-10-CM), since when, and until when. One is the
 * primary diagnosis, the one a superbill or claim names first. A clinical record: it takes a specialty,
 * and for a sensitive one (behavioral health) only that specialty's clinicians read it, like the notes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_diagnoses', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->ulid('ulid')->unique();
            // the indexes below start with it
            $table->tenantForeignId('patient_id', 'patients', index: false);
            $table->foreignId('diagnosis_code_id')->constrained('diagnosis_codes')->restrictOnDelete();
            $table->tenantForeignId('provider_id', 'providers', index: false)->comment('who diagnosed; indexed with diagnosed_on below (the codes they gave lately)');
            $table->unsignedBigInteger('specialty_id')->comment('set by the database (clinical_pkg.patient_diagnoses_take_the_specialty): the diagnosing provider\'s, else the clinic\'s only one; decides who may read it');
            $table->boolean('is_primary')->default(false)->comment('named first on a superbill or claim; one per client among the current ones');
            $table->date('diagnosed_on');
            $table->date('resolved_on')->nullable()->comment('no longer current: kept in the history, never deleted');
            $table->auditColumns();

            $table->index(['organization_id', 'patient_id', 'resolved_on']);
            $table->index(['organization_id', 'diagnosis_code_id']);
            $table->index(['organization_id', 'provider_id', 'diagnosed_on']);
            $table->foreign(['organization_id', 'specialty_id'])->references(['organization_id', 'specialty_id'])->on('organization_specialties')->restrictOnDelete();
            $table->index(['organization_id', 'specialty_id']);

            $table->comment('A client\'s diagnoses (ICD-10-CM), current and resolved. Clinical: read by the specialty\'s clinicians.');
        });
        Constraint::uniqueWhere('patient_diagnoses', 'once_while_current', 'organization_id, patient_id, diagnosis_code_id', 'resolved_on IS NULL');
        Constraint::uniqueWhere('patient_diagnoses', 'one_primary', 'organization_id, patient_id', 'is_primary AND resolved_on IS NULL');
        Constraint::check('patient_diagnoses', 'resolved_after_diagnosed', 'resolved_on IS NULL OR resolved_on >= diagnosed_on');
        Constraint::check('patient_diagnoses', 'primary_is_current', 'NOT (is_primary AND resolved_on IS NOT NULL)');

        // Who may read a diagnosis follows the specialty it was made in: the diagnosing provider's, when
        // they practise one; else the clinic's only one. Otherwise the code must name it.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION clinical_pkg.patient_diagnoses_take_the_specialty() RETURNS trigger LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
            BEGIN
                IF NEW.specialty_id IS NULL THEN
                    SELECT min(specialty_id) INTO NEW.specialty_id FROM provider_specialties
                    WHERE organization_id = NEW.organization_id AND provider_id = NEW.provider_id HAVING count(*) = 1;
                END IF;
                IF NEW.specialty_id IS NULL THEN
                    SELECT min(specialty_id) INTO NEW.specialty_id FROM organization_specialties
                    WHERE organization_id = NEW.organization_id HAVING count(*) = 1;
                END IF;
                IF NEW.specialty_id IS NULL THEN
                    RAISE EXCEPTION 'Choose the specialty this diagnosis belongs to' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END $$
        SQL);
        DB::statement("COMMENT ON FUNCTION clinical_pkg.patient_diagnoses_take_the_specialty IS 'Trigger: a diagnosis with no specialty takes the one its provider practises, else the clinic''s only one; otherwise it must name one.'");
        DB::statement('CREATE TRIGGER patient_diagnoses_take_the_specialty BEFORE INSERT OR UPDATE OF specialty_id ON patient_diagnoses FOR EACH ROW EXECUTE FUNCTION clinical_pkg.patient_diagnoses_take_the_specialty()');

        // A merge of charts (MergePatients) is done by whoever may edit charts, who may not read clinical
        // records: the database moves the diagnoses without anyone reading them. The kept chart's current
        // diagnoses win: the duplicate's same current code goes, and its primary yields to the kept one's.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION clinical_pkg.patient_diagnoses_move(p_from_patient_id bigint, p_to_patient_id bigint) RETURNS integer
            LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
            DECLARE
                moved integer;
            BEGIN
                DELETE FROM patient_diagnoses duplicate
                WHERE duplicate.organization_id = core_pkg.current_organization_id() AND duplicate.patient_id = p_from_patient_id AND duplicate.resolved_on IS NULL
                  AND EXISTS (SELECT FROM patient_diagnoses kept WHERE kept.organization_id = duplicate.organization_id AND kept.patient_id = p_to_patient_id
                              AND kept.diagnosis_code_id = duplicate.diagnosis_code_id AND kept.resolved_on IS NULL);
                IF EXISTS (SELECT FROM patient_diagnoses WHERE organization_id = core_pkg.current_organization_id() AND patient_id = p_to_patient_id AND is_primary AND resolved_on IS NULL) THEN
                    UPDATE patient_diagnoses SET is_primary = false
                    WHERE organization_id = core_pkg.current_organization_id() AND patient_id = p_from_patient_id AND is_primary;
                END IF;
                UPDATE patient_diagnoses SET patient_id = p_to_patient_id
                WHERE organization_id = core_pkg.current_organization_id() AND patient_id = p_from_patient_id;
                GET DIAGNOSTICS moved = ROW_COUNT;
                RETURN moved;
            END $$
        SQL);
        DB::statement('REVOKE ALL ON FUNCTION clinical_pkg.patient_diagnoses_move(bigint, bigint) FROM PUBLIC');
        DB::statement('GRANT EXECUTE ON FUNCTION clinical_pkg.patient_diagnoses_move(bigint, bigint) TO '.RowLevelSecurity::RUNTIME_ROLE);
        DB::statement("COMMENT ON FUNCTION clinical_pkg.patient_diagnoses_move IS 'Moves a merged chart''s diagnoses to the chart kept, in the current clinic, without anyone reading them; returns how many moved. ClinicalPkg::moveDiagnoses.'");

        RowLevelSecurity::clinical('patient_diagnoses');
        Stamps::on('patient_diagnoses');
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_diagnoses');
        DB::statement('DROP FUNCTION IF EXISTS clinical_pkg.patient_diagnoses_take_the_specialty()');
        DB::statement('DROP FUNCTION IF EXISTS clinical_pkg.patient_diagnoses_move(bigint, bigint)');
    }
};
