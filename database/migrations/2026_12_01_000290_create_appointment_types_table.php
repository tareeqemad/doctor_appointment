<?php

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
        Schema::create('appointment_types', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('name', 100);
            $table->string('code', 20);
            $table->unsignedBigInteger('specialty_id')->comment('the line of care it belongs to: decides its clinical record and who may read it');
            $table->string('category', 20)->comment('new_patient | follow_up | procedure | annual | same_day');
            $table->string('audience', 10)->default('individual')->comment('TypeAudience: individual | couple | family (who its sessions are for)');
            $table->smallInteger('default_duration_minutes');
            $table->smallInteger('buffer_before_minutes')->default(0);
            $table->smallInteger('buffer_after_minutes')->default(0);
            $table->string('allowed_visit_mode', 15)->default('in_person')->comment('in_person | telehealth | either');
            $table->char('color', 7)->nullable();
            $table->integer('min_notice_minutes')->default(0);
            $table->smallInteger('max_days_ahead')->default(180);
            $table->smallInteger('recall_interval_days')->nullable();
            $table->boolean('is_referral_required')->default(false);
            $table->boolean('is_prior_auth_required')->default(false);
            $table->string('approval_policy', 15)->default('new_patients')->comment('ApprovalPolicy: which Pulse and online bookings wait for staff approval');
            $table->boolean('can_agent_book')->default(true);
            $table->boolean('can_patient_book')->default(false)->comment('offered on the clinic\'s online booking page');
            $table->boolean('has_new_patient_forms')->default(true)->comment('a new client booked for it gets the forms marked for new clients (off: a free consultation, before they are a client)');
            $table->string('procedure_code', 10)->nullable()->comment('billed as by default: a CPT code from the clinic procedure_codes list (90837); each session keeps its own copy');
            $table->integer('fee_cents')->nullable()->comment('the full fee for one session, US cents; each session keeps its own copy');
            $table->boolean('is_active')->default(true);
            $table->auditColumns();

            $table->unique(['organization_id', 'code']);
            $table->foreign(['organization_id', 'specialty_id'])->references(['organization_id', 'specialty_id'])->on('organization_specialties')->restrictOnDelete();
            $table->index(['organization_id', 'specialty_id']);

            $table->comment('What can be booked (intake, follow-up, couples session...), with length and who it is for.');
        });
        Constraint::in('appointment_types', 'category', ['new_patient', 'follow_up', 'procedure', 'annual', 'same_day']);
        Constraint::in('appointment_types', 'allowed_visit_mode', ['in_person', 'telehealth', 'either']);
        Constraint::in('appointment_types', 'approval_policy', ['never', 'new_patients', 'always']);
        Constraint::in('appointment_types', 'audience', ['individual', 'couple', 'family']);
        // the online booking page books for one person (a couple or family is set up by the clinic first)
        Constraint::check('appointment_types', 'online_for_one', "audience = 'individual' OR NOT can_patient_book");
        Constraint::check('appointment_types', 'valid_color', "color IS NULL OR color ~ '^#[0-9A-Fa-f]{6}$'");
        Constraint::check('appointment_types', 'positive_duration', 'default_duration_minutes > 0');
        Constraint::check('appointment_types', 'valid_fee', 'fee_cents IS NULL OR fee_cents >= 0');
        Constraint::check('appointment_types', 'valid_buffers', 'buffer_before_minutes >= 0 AND buffer_after_minutes >= 0');
        Constraint::check('appointment_types', 'valid_window', 'min_notice_minutes >= 0 AND max_days_ahead > 0');

        // A clinic with one specialty never has to name it: a new visit type takes it. A clinic with
        // several names it, or the type is refused with a sentence instead of a NOT NULL error.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION scheduling_pkg.appointment_types_take_the_specialty() RETURNS trigger LANGUAGE plpgsql SET search_path = public AS $$
            BEGIN
                IF NEW.specialty_id IS NULL THEN
                    SELECT min(specialty_id) INTO NEW.specialty_id FROM organization_specialties
                    WHERE organization_id = NEW.organization_id HAVING count(*) = 1;
                    IF NEW.specialty_id IS NULL THEN
                        RAISE EXCEPTION 'Choose the specialty this visit type belongs to' USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                RETURN NEW;
            END $$
        SQL);
        DB::statement("COMMENT ON FUNCTION scheduling_pkg.appointment_types_take_the_specialty IS 'Trigger: a visit type with no specialty takes the clinic''s only one; with several, it must name one.'");
        DB::statement('CREATE TRIGGER appointment_types_take_the_specialty BEFORE INSERT OR UPDATE OF specialty_id ON appointment_types FOR EACH ROW EXECUTE FUNCTION scheduling_pkg.appointment_types_take_the_specialty()');

        RowLevelSecurity::enable('appointment_types');
        Stamps::on('appointment_types');
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_types');
        DB::statement('DROP FUNCTION IF EXISTS scheduling_pkg.appointment_types_take_the_specialty()');
    }
};
