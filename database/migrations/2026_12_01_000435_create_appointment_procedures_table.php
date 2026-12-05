<?php

use App\Models\Constant;
use App\Support\Database\Constraint;
use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a session is billed as: one row per code (CPT or HCPCS). The first is its main code, copied from its
 * type when it is booked, however it is booked; an add-on follows it (90785 interactive complexity beside
 * 90837). Each code has its own fee, so a session owes the sum of its lines. The provider changes them beside
 * the note; a superbill copies them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointment_procedures', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            // the unique keys below start with it
            $table->tenantForeignId('appointment_id', 'appointments', 'cascade', index: false);
            $table->smallInteger('position')->comment('1 = the main code, then its add-ons, in the order a superbill lists them');
            $table->string('procedure_code', 10)->comment('a code from the clinic procedure_codes list (90837)');
            $table->smallInteger('units')->default(1)->comment('how many times it is billed (a timed add-on, 90840, may be more than once)');
            $table->integer('fee_cents')->nullable()->comment('the fee for this code, US cents, all units together; null: no fee yet');
            $table->auditColumns();

            $table->unique(['organization_id', 'appointment_id', 'position']);
            $table->unique(['organization_id', 'appointment_id', 'procedure_code']);

            $table->comment('What a session is billed as: its main code and add-ons, each with its fee.');
        });
        Constraint::check('appointment_procedures', 'valid_line', 'position > 0 AND units > 0 AND (fee_cents IS NULL OR fee_cents >= 0)');
        // an add-on (Constant::ADD_ON_PROCEDURE_CODES) is billed beside a main code, never first
        Constraint::check('appointment_procedures', 'main_code_first', 'position > 1 OR procedure_code NOT IN ('.Constant::addOnCodesSql().')');

        // A session's add-ons stand beside its main code: lines it still has include position 1, whoever
        // writes them. Checked at commit, so a session's lines can be rewritten in any order in one transaction;
        // a session that is gone (its lines go with it) is not checked.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION scheduling_pkg.appointment_procedures_keep_the_main_code() RETURNS trigger LANGUAGE plpgsql SET search_path = public AS $$
            DECLARE line appointment_procedures%ROWTYPE := coalesce(NEW, OLD);
            BEGIN
                IF EXISTS (SELECT FROM appointment_procedures WHERE organization_id = line.organization_id AND appointment_id = line.appointment_id)
                   AND NOT EXISTS (SELECT FROM appointment_procedures WHERE organization_id = line.organization_id AND appointment_id = line.appointment_id AND position = 1) THEN
                    RAISE EXCEPTION 'Add-on codes need a main code' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NULL;
            END $$
        SQL);
        DB::statement("COMMENT ON FUNCTION scheduling_pkg.appointment_procedures_keep_the_main_code IS 'Constraint trigger: a session''s billing lines include its main code (position 1), checked at commit.'");
        DB::statement('CREATE CONSTRAINT TRIGGER appointment_procedures_keep_the_main_code AFTER INSERT OR UPDATE OR DELETE ON appointment_procedures DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION scheduling_pkg.appointment_procedures_keep_the_main_code()');

        // A session is billed as its type says when it is booked, however it is booked (staff, Pulse, a
        // link, an import): its first line is the type's code and fee. Later changes are the provider's.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION scheduling_pkg.appointments_take_the_billing() RETURNS trigger LANGUAGE plpgsql SET search_path = public AS $$
            BEGIN
                INSERT INTO appointment_procedures (organization_id, appointment_id, position, procedure_code, fee_cents)
                SELECT NEW.organization_id, NEW.id, 1, type.procedure_code, type.fee_cents
                  FROM appointment_types type
                 WHERE type.organization_id = NEW.organization_id AND type.id = NEW.appointment_type_id AND type.procedure_code IS NOT NULL;
                RETURN NULL;
            END $$
        SQL);
        DB::statement("COMMENT ON FUNCTION scheduling_pkg.appointments_take_the_billing IS 'Trigger: a new session is billed as its type''s code and fee (its first appointment_procedures line).'");
        DB::statement('CREATE TRIGGER appointments_take_the_billing AFTER INSERT ON appointments FOR EACH ROW EXECUTE FUNCTION scheduling_pkg.appointments_take_the_billing()');

        RowLevelSecurity::enable('appointment_procedures');
        Stamps::on('appointment_procedures');
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS appointments_take_the_billing ON appointments');
        Schema::dropIfExists('appointment_procedures');
        DB::statement('DROP FUNCTION IF EXISTS scheduling_pkg.appointments_take_the_billing()');
        DB::statement('DROP FUNCTION IF EXISTS scheduling_pkg.appointment_procedures_keep_the_main_code()');
    }
};
