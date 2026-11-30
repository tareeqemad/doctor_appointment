<?php

use App\Support\Database\Constraint;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Editable lookup lists (same idea as gfc's CONSTANT_TB / CONSTANT_DETAILS_TB).
 *
 * constants         one row per list, shared by every organization ("cancellation_reasons")
 * constant_details  the values of a list, per organization, so each clinic can edit its own
 *
 * Other tables store the value's code (e.g. appointments.cancellation_reason = 'patient_sick').
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('constants', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();                    // cancellation_reasons
            $table->string('name', 100);                             // Cancellation reasons
            $table->string('description', 255)->nullable();
            $table->auditColumns();
        });

        Schema::create('constant_details', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->foreignId('constant_id')->index()->constrained()->restrictOnDelete();
            $table->string('code', 50);                              // patient_sick
            $table->string('name', 150);                             // Patient is sick
            $table->smallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);             // retired values stay for old records
            $table->auditColumns();

            $table->unique(['organization_id', 'constant_id', 'code']);
            $table->index(['organization_id', 'constant_id', 'sort_order']);
        });

        Constraint::check('constant_details', 'valid_sort_order', 'sort_order >= 0');

        RowLevelSecurity::enable('constant_details');
    }

    public function down(): void
    {
        Schema::dropIfExists('constant_details');
        Schema::dropIfExists('constants');
    }
};
