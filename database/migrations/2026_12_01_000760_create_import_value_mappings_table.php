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
        // "Dr. Smith" → provider ulid, "FU" → follow_up type.
        Schema::create('import_value_mappings', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('source_system_name', 100);
            $table->string('field', 30)->comment('provider | appointment_type | payer | status | location');
            $table->string('source_value', 150);
            $table->string('target_value', 150);
            $table->auditColumns();

            $table->unique(['organization_id', 'source_system_name', 'field', 'source_value']);

            $table->comment('What a value in the old program means here (a name to a provider, a code to a type).');
        });
        Constraint::in('import_value_mappings', 'field', ['provider', 'appointment_type', 'payer', 'status', 'location']);

        RowLevelSecurity::enable('import_value_mappings');
        Stamps::on('import_value_mappings');
    }

    public function down(): void
    {
        Schema::dropIfExists('import_value_mappings');
    }
};
