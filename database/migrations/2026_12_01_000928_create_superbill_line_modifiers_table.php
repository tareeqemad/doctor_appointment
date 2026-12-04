<?php

use App\Support\Database\Constraint;
use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The modifiers on a superbill line, in order, up to four as on a claim: 95 for a video session, HO for a
 * master's-level clinician. The code is a constant (procedure_modifiers), so a clinic adds one without a release.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('superbill_line_modifiers', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            // the unique keys below start with it
            $table->tenantForeignId('superbill_line_id', 'superbill_lines', 'cascade', index: false);
            $table->smallInteger('position')->comment('1 to 4, the order printed');
            $table->char('modifier', 2)->comment('code from constants: procedure_modifiers');
            $table->auditColumns();

            $table->unique(['organization_id', 'superbill_line_id', 'position']);
            $table->unique(['organization_id', 'superbill_line_id', 'modifier']);

            $table->comment('The modifiers on a superbill line (95 for video), up to four, in order.');
        });
        Constraint::check('superbill_line_modifiers', 'valid_position', 'position BETWEEN 1 AND 4');
        Constraint::check('superbill_line_modifiers', 'valid_modifier', "modifier ~ '^[A-Z0-9]{2}$'");

        RowLevelSecurity::enable('superbill_line_modifiers');
        RowLevelSecurity::appendOnly('superbill_line_modifiers');   // issued with its superbill, never changed
        Stamps::on('superbill_line_modifiers');
    }

    public function down(): void
    {
        Schema::dropIfExists('superbill_line_modifiers');
    }
};
