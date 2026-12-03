<?php

use App\Support\Database\Constraint;
use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_identifiers', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('patient_id', 'patients');
            $table->string('identifier_type', 30)->comment('legacy_chart_number | external_system_id | drivers_license');
            $table->string('source_system', 100)->nullable();
            $table->text('value')->comment('encrypted');
            $table->char('value_hash', 64);
            $table->boolean('is_active')->default(true);
            $table->auditColumns();

            $table->unique(['organization_id', 'identifier_type', 'source_system', 'value_hash'])->nullsNotDistinct();

            $table->comment('Other numbers a patient is known by (old chart numbers), kept searchable.');
        });
        Constraint::in('patient_identifiers', 'identifier_type', ['legacy_chart_number', 'external_system_id', 'drivers_license']);

        RowLevelSecurity::enable('patient_identifiers');
        Stamps::on('patient_identifiers');
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_identifiers');
    }
};
