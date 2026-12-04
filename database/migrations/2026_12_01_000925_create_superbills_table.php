<?php

use App\Support\Database\Constraint;
use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A superbill: the itemized statement a client sends their insurer to be paid back for sessions they paid
 * for themselves. Issued once and never changed: everything it prints is kept in its snapshot, as it was,
 * so the PDF reads the same however the chart or the settings change later. A wrong one is voided (its
 * sessions are then free for a new one), never edited or deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('superbills', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->ulid('ulid')->unique();
            // the index below starts with it
            $table->tenantForeignId('patient_id', 'patients', index: false);
            $table->tenantForeignId('provider_id', 'providers')->comment('the rendering provider of its sessions');
            $table->integer('superbill_number')->comment('set by the database (billing_pkg.superbills_take_a_number): 1, 2, 3 … per clinic, printed SB-0001');
            $table->date('starts_on')->comment('the period it covers');
            $table->date('ends_on');
            $table->integer('total_fee_cents')->comment('what its sessions cost, US cents');
            $table->integer('total_paid_cents')->comment('what the client had paid for them when it was issued');
            $table->string('status', 10)->default('issued')->comment('SuperbillStatus: issued | voided');
            $table->string('issued_by_type', 10)->comment('staff | system (the monthly run)');
            $table->string('layout', 30)->default('standard')->comment('how it is drawn: standard (room for a clinic\'s own layouts)');
            $table->smallInteger('layout_version')->default(1)->comment('the version of that layout it was issued with');
            $table->text('snapshot')->comment('everything it prints, as it was when issued (practice, providers, client, diagnoses, lines, totals), encrypted');
            $table->timestampTz('shared_at')->nullable()->comment('put in the client\'s portal; NULL = only staff see it');
            $table->timestampTz('voided_at')->nullable();
            $table->string('void_reason', 300)->nullable();
            $table->foreignId('voided_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->auditColumns();

            $table->unique(['organization_id', 'superbill_number']);
            $table->index(['organization_id', 'patient_id', 'created_at']);
            $table->index(['organization_id', 'status', 'created_at']);

            $table->comment('Superbills: the itemized statements clients send their insurer. Issued once, then only shared or voided.');
        });
        Constraint::in('superbills', 'status', ['issued', 'voided']);
        Constraint::in('superbills', 'issued_by_type', ['staff', 'system']);
        Constraint::check('superbills', 'dates_in_order', 'ends_on >= starts_on');
        Constraint::check('superbills', 'valid_totals', 'total_fee_cents >= 0 AND total_paid_cents >= 0');
        Constraint::check('superbills', 'voided_with_reason', "(status = 'voided') = (voided_at IS NOT NULL AND void_reason IS NOT NULL)");

        // The next number in the clinic: one at a time per clinic (an advisory lock until the transaction
        // ends), so two superbills issued at once never share a number.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION billing_pkg.superbills_take_a_number() RETURNS trigger LANGUAGE plpgsql SET search_path = public AS $$
            BEGIN
                PERFORM pg_advisory_xact_lock(hashtext('superbills'), NEW.organization_id::integer);
                SELECT coalesce(max(superbill_number), 0) + 1 INTO NEW.superbill_number FROM superbills WHERE organization_id = NEW.organization_id;
                RETURN NEW;
            END $$
        SQL);
        DB::statement("COMMENT ON FUNCTION billing_pkg.superbills_take_a_number IS 'Trigger: a new superbill takes the clinic''s next number, one at a time per clinic.'");
        DB::statement('CREATE TRIGGER superbills_take_a_number BEFORE INSERT ON superbills FOR EACH ROW EXECUTE FUNCTION billing_pkg.superbills_take_a_number()');

        RowLevelSecurity::enable('superbills');
        // issued once: later, only sharing it or voiding it is written
        RowLevelSecurity::appendOnly('superbills', ['status', 'shared_at', 'voided_at', 'void_reason', 'voided_by_user_id', 'updated_by_user_id', 'updated_at']);
        Stamps::on('superbills');
    }

    public function down(): void
    {
        Schema::dropIfExists('superbills');
        DB::statement('DROP FUNCTION IF EXISTS billing_pkg.superbills_take_a_number()');
    }
};
