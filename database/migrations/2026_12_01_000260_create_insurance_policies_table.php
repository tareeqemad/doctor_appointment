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
        Schema::create('insurance_policies', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('patient_id', 'patients');
            $table->tenantForeignId('payer_id', 'payers');
            $table->string('coverage_order', 10)->comment('primary | secondary | tertiary');
            $table->text('member_number')->comment('the number on the insurance card, encrypted');
            $table->string('group_number', 50)->nullable();
            $table->string('plan_name', 150)->nullable();
            $table->string('subscriber_relationship', 20)->default('self');
            $table->text('subscriber_name')->nullable()->comment('encrypted');
            $table->text('subscriber_date_of_birth')->nullable()->comment('encrypted');
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->tenantForeignId('card_front_patient_document_id', 'patient_documents')->nullable();
            $table->tenantForeignId('card_back_patient_document_id', 'patient_documents')->nullable();
            $table->auditColumns();
            $table->softDeletesTz();

            $table->comment('A patient\'s insurance coverage, in order (primary, secondary), with its dates.');
        });

        Constraint::in('insurance_policies', 'coverage_order', ['primary', 'secondary', 'tertiary']);
        Constraint::in('insurance_policies', 'subscriber_relationship', ['self', 'spouse', 'child', 'other']);

        // One primary (secondary, …) policy at a time: periods of the same order may not overlap.
        DB::statement("ALTER TABLE insurance_policies ADD CONSTRAINT insurance_policies_no_overlap EXCLUDE USING gist (
            patient_id WITH =, coverage_order WITH =, daterange(starts_on, ends_on, '[]') WITH &&
        ) WHERE (deleted_at IS NULL)");
        // When the patient is the policy holder, the holder's name and birth date are the patient's own.
        Constraint::check('insurance_policies', 'self_has_no_subscriber_copy', "subscriber_relationship <> 'self' OR (subscriber_name IS NULL AND subscriber_date_of_birth IS NULL)");
        Constraint::check('insurance_policies', 'dates_in_order', 'ends_on IS NULL OR starts_on IS NULL OR ends_on >= starts_on');

        RowLevelSecurity::enable('insurance_policies');
        Stamps::on('insurance_policies');
    }

    public function down(): void
    {
        Schema::dropIfExists('insurance_policies');
    }
};
