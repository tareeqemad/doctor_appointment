<?php

use App\Support\Database\Constraint;
use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The diagnoses a superbill lists, in order: position 1 prints as A, up to 12 (L), as on a claim. Its lines
 * point at them (superbill_line_diagnoses). Points at the chart's diagnosis rather than copying its code:
 * who may read the code stays the diagnosis's (clinical RLS); the printed superbill reads its snapshot.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('superbill_diagnoses', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            // the unique keys below start with it
            $table->tenantForeignId('superbill_id', 'superbills', 'cascade', index: false);
            $table->tenantForeignId('patient_diagnosis_id', 'patient_diagnoses');
            $table->smallInteger('position')->comment('1 = A, the first diagnosis listed; up to 12 (L)');
            $table->auditColumns();

            $table->unique(['organization_id', 'superbill_id', 'position']);
            $table->unique(['organization_id', 'superbill_id', 'patient_diagnosis_id']);
            // the lines' pointers name a diagnosis of their own superbill
            $table->unique(['organization_id', 'id', 'superbill_id']);

            $table->comment('The diagnoses a superbill lists, A to L, each the chart\'s diagnosis it was issued with.');
        });
        Constraint::check('superbill_diagnoses', 'valid_position', 'position BETWEEN 1 AND 12');

        RowLevelSecurity::enable('superbill_diagnoses');
        RowLevelSecurity::appendOnly('superbill_diagnoses');   // issued with its superbill, never changed
        Stamps::on('superbill_diagnoses');
    }

    public function down(): void
    {
        Schema::dropIfExists('superbill_diagnoses');
    }
};
