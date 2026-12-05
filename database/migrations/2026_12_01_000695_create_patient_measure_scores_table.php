<?php

use App\Support\Database\Constraint;
use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The score of a completed measure (a PHQ-9 the client filled in): its total, the band it fell in then,
 * and whether a safety question was answered above 0. Scored by the app the moment the form is
 * completed, never typed. A clinical record of the measure's specialty: for behavioral health only its
 * clinicians read it. The client and the chart are the form's (patient_forms), so a merge moves it with
 * the form. The client who completes it may not read clinical records, so it is written through
 * clinical_pkg.patient_measure_scores_record.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_measure_scores', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('patient_form_id', 'patient_forms', index: false)->comment('the completed form it scores; unique below');
            $table->unsignedBigInteger('specialty_id')->comment('set by the database: its measure\'s; decides who may read it');
            $table->smallInteger('total_score');
            $table->smallInteger('band_level')->comment('measure_bands.level when scored: 1 the lowest');
            $table->string('band', 40)->comment('the band\'s label when scored (Moderate): kept, so bands changed later never rewrite it');
            $table->boolean('has_critical_answer')->comment('a safety question (measure_items.is_critical) answered above 0');
            $table->auditColumns();

            $table->unique(['organization_id', 'patient_form_id']);
            $table->foreign(['organization_id', 'specialty_id'])->references(['organization_id', 'specialty_id'])->on('organization_specialties')->restrictOnDelete();
            $table->index(['organization_id', 'specialty_id']);

            $table->comment('The score of a completed measure (PHQ-9, GAD-7). Clinical: read by the specialty\'s clinicians.');
        });
        Constraint::check('patient_measure_scores', 'valid_score', 'total_score >= 0 AND band_level >= 1');

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION clinical_pkg.patient_measure_scores_take_the_specialty() RETURNS trigger LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
            BEGIN
                SELECT measure.specialty_id INTO NEW.specialty_id FROM patient_forms form
                JOIN form_templates template ON template.organization_id = form.organization_id AND template.id = form.form_template_id
                JOIN measures measure ON measure.id = template.measure_id
                WHERE form.organization_id = NEW.organization_id AND form.id = NEW.patient_form_id;
                IF NEW.specialty_id IS NULL THEN
                    RAISE EXCEPTION 'Only a measure''s form has a score' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END $$
        SQL);
        DB::statement("COMMENT ON FUNCTION clinical_pkg.patient_measure_scores_take_the_specialty IS 'Trigger: a measure''s score takes its measure''s specialty, never the code''s; a form that is no measure has no score.'");
        DB::statement('CREATE TRIGGER patient_measure_scores_take_the_specialty BEFORE INSERT OR UPDATE OF patient_form_id, specialty_id ON patient_measure_scores FOR EACH ROW EXECUTE FUNCTION clinical_pkg.patient_measure_scores_take_the_specialty()');

        // The client completes the form (a link or the portal) and may not read clinical records, so the
        // score is written here, once per completed form of the current clinic, and read back by clinicians.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION clinical_pkg.patient_measure_scores_record(p_patient_form_id bigint, p_total_score smallint, p_band_level smallint, p_band varchar, p_has_critical_answer boolean) RETURNS void
            LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
            BEGIN
                IF NOT EXISTS (SELECT FROM patient_forms WHERE organization_id = core_pkg.current_organization_id() AND id = p_patient_form_id AND status = 'completed') THEN
                    RAISE EXCEPTION 'Only a completed form of this clinic is scored' USING ERRCODE = 'check_violation';
                END IF;
                INSERT INTO patient_measure_scores (organization_id, patient_form_id, total_score, band_level, band, has_critical_answer)
                VALUES (core_pkg.current_organization_id(), p_patient_form_id, p_total_score, p_band_level, p_band, p_has_critical_answer)
                ON CONFLICT (organization_id, patient_form_id) DO NOTHING;
            END $$
        SQL);
        DB::statement('REVOKE ALL ON FUNCTION clinical_pkg.patient_measure_scores_record(bigint, smallint, smallint, varchar, boolean) FROM PUBLIC');
        DB::statement('GRANT EXECUTE ON FUNCTION clinical_pkg.patient_measure_scores_record(bigint, smallint, smallint, varchar, boolean) TO '.RowLevelSecurity::RUNTIME_ROLE);
        DB::statement("COMMENT ON FUNCTION clinical_pkg.patient_measure_scores_record IS 'Keeps the score of a completed measure of the current clinic, once, for a client who may not read clinical records. ClinicalPkg::recordMeasureScore.'");

        RowLevelSecurity::clinical('patient_measure_scores');
        Stamps::on('patient_measure_scores');
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_measure_scores');
        DB::statement('DROP FUNCTION IF EXISTS clinical_pkg.patient_measure_scores_take_the_specialty()');
        DB::statement('DROP FUNCTION IF EXISTS clinical_pkg.patient_measure_scores_record(bigint, smallint, smallint, varchar, boolean)');
    }
};
