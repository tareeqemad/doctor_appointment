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
        // "Pt Name" in the old program → first_name / last_name.
        Schema::create('import_column_mappings', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('source_system_name', 100);
            $table->string('entity', 30);
            $table->string('source_column', 100);
            $table->string('target_field', 100);
            $table->string('transform', 50)->nullable()->comment('date_mdy | phone_e164 | upper | split_name');
            $table->auditColumns();

            $table->unique(['organization_id', 'source_system_name', 'entity', 'source_column']);

            $table->comment('Which column of the old program\'s file holds which field.');
        });
        Constraint::in('import_column_mappings', 'entity', ['patients', 'appointments', 'insurance_policies', 'providers']);
        Constraint::in('import_column_mappings', 'transform', ['date_mdy', 'phone_e164', 'upper', 'split_name']);

        RowLevelSecurity::enable('import_column_mappings');
        Stamps::on('import_column_mappings');
    }

    public function down(): void
    {
        Schema::dropIfExists('import_column_mappings');
    }
};
