<?php

use App\Support\Database\Constraint;
use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One code billed for a session on a superbill: plain columns, so reports, client statements and later
 * insurance claims read them without opening the encrypted snapshot. A session may carry an add-on code
 * beside its main one (90785 with 90837), each its own line; its modifiers and diagnosis pointers are rows
 * of their own (superbill_line_modifiers, superbill_line_diagnoses). A session is on one issued superbill
 * at most; voiding the superbill frees it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('superbill_lines', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            // the unique key below starts with it
            $table->tenantForeignId('superbill_id', 'superbills', 'cascade', index: false);
            $table->tenantForeignId('appointment_id', 'appointments');
            $table->date('service_on')->comment('the session\'s day, in the clinic\'s time');
            $table->char('place_of_service', 2)->comment('CMS place of service code: 11 office, 10 telehealth at home, 02 telehealth elsewhere (code from constants: places_of_service)');
            $table->string('procedure_code', 10)->comment('the CPT or HCPCS code billed');
            $table->smallInteger('units')->default(1);
            $table->smallInteger('minutes')->nullable()->comment('how long the session was (for a timed code)');
            $table->integer('fee_cents');
            $table->integer('paid_cents')->comment('what the client had paid for it when the superbill was issued');
            $table->auditColumns();

            $table->unique(['organization_id', 'superbill_id', 'appointment_id', 'procedure_code']);
            // a line's diagnosis pointers stay on its superbill
            $table->unique(['organization_id', 'id', 'superbill_id']);

            $table->comment('The codes billed on a superbill: one line per session and code, with its place of service, units and fee.');
        });
        Constraint::check('superbill_lines', 'valid_amounts', 'fee_cents >= 0 AND paid_cents >= 0 AND units > 0');

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION billing_pkg.superbill_lines_once_per_session() RETURNS trigger LANGUAGE plpgsql SET search_path = public AS $$
            BEGIN
                -- one superbill at a time per session, so two issued at once can't both take it
                PERFORM pg_advisory_xact_lock(hashtext('superbill_lines'), NEW.appointment_id::integer);
                IF EXISTS (SELECT FROM superbill_lines line JOIN superbills bill ON bill.organization_id = line.organization_id AND bill.id = line.superbill_id
                           WHERE line.organization_id = NEW.organization_id AND line.appointment_id = NEW.appointment_id
                             AND line.superbill_id <> NEW.superbill_id AND bill.status = 'issued') THEN
                    RAISE EXCEPTION 'That session is already on a superbill: void that one first' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END $$
        SQL);
        DB::statement("COMMENT ON FUNCTION billing_pkg.superbill_lines_once_per_session IS 'Trigger: a session is on one issued superbill at most (voiding a superbill frees its sessions).'");
        DB::statement('CREATE TRIGGER superbill_lines_once_per_session BEFORE INSERT ON superbill_lines FOR EACH ROW EXECUTE FUNCTION billing_pkg.superbill_lines_once_per_session()');

        RowLevelSecurity::enable('superbill_lines');
        RowLevelSecurity::appendOnly('superbill_lines');   // issued with its superbill, never changed
        Stamps::on('superbill_lines');
    }

    public function down(): void
    {
        Schema::dropIfExists('superbill_lines');
        DB::statement('DROP FUNCTION IF EXISTS billing_pkg.superbill_lines_once_per_session()');
    }
};
