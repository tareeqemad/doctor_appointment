<?php

use App\Support\Database\Stamps;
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
 * RLS and the updated_at triggers come from the enable_row_level_security migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('constants', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique()->comment('cancellation_reasons');
            $table->string('name', 100)->comment('Cancellation reasons');
            $table->string('description', 255)->nullable();
            $table->auditColumns();

            $table->comment('The lookup lists (cancellation reasons, referral sources...): one row per list, shared.');
        });

        Stamps::on('constants');
    }

    public function down(): void
    {
        Schema::dropIfExists('constants');
    }
};
