<?php

use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The visit flow, step by step. The latest row is the current stage; created_at is when it moved.
        Schema::create('appointment_stage_changes', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('appointment_id', 'appointments');
            $table->tenantForeignId('from_visit_stage_id', 'visit_stages')->nullable();
            $table->tenantForeignId('to_visit_stage_id', 'visit_stages');
            $table->auditColumns();

            $table->comment('Each step a visit moved through on the front-desk flow, with when; feeds wait times.');
        });

        RowLevelSecurity::enable('appointment_stage_changes');
        RowLevelSecurity::appendOnly('appointment_stage_changes');   // history: rows are added, never changed
        Stamps::on('appointment_stage_changes');
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_stage_changes');
    }
};
