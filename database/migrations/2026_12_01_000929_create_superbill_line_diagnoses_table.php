<?php

use App\Support\Database\Constraint;
use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A superbill line's diagnosis pointers, in order, up to four as on a claim: each one of its superbill's
 * diagnoses. Printed as the diagnoses' letters (AB); the letters are never stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('superbill_line_diagnoses', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->unsignedBigInteger('superbill_id')->comment('the line\'s superbill: its pointers name that superbill\'s diagnoses only');
            // the unique keys below start with it
            $table->tenantForeignId('superbill_line_id', 'superbill_lines', 'cascade', index: false);
            $table->tenantForeignId('superbill_diagnosis_id', 'superbill_diagnoses');
            $table->smallInteger('position')->comment('1 to 4, the order the pointers print (the first is the main reason for the service)');
            $table->auditColumns();

            $table->unique(['organization_id', 'superbill_line_id', 'position']);
            $table->unique(['organization_id', 'superbill_line_id', 'superbill_diagnosis_id']);
            $table->index(['organization_id', 'superbill_id']);

            $table->comment('The diagnoses a superbill line points at (A to L), up to four, in order.');
        });
        Constraint::check('superbill_line_diagnoses', 'valid_position', 'position BETWEEN 1 AND 4');
        Constraint::agrees('superbill_line_diagnoses', ['superbill_line_id', 'superbill_id'], 'superbill_lines', ['id', 'superbill_id']);
        Constraint::agrees('superbill_line_diagnoses', ['superbill_diagnosis_id', 'superbill_id'], 'superbill_diagnoses', ['id', 'superbill_id']);

        RowLevelSecurity::enable('superbill_line_diagnoses');
        RowLevelSecurity::appendOnly('superbill_line_diagnoses');   // issued with its superbill, never changed
        Stamps::on('superbill_line_diagnoses');
    }

    public function down(): void
    {
        Schema::dropIfExists('superbill_line_diagnoses');
    }
};
