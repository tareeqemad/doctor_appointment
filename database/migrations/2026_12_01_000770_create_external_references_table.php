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
        // Makes re-imports update instead of duplicate. Not for patients: their old numbers are
        // PHI and live, encrypted and searchable, in patient_identifiers.
        Schema::create('external_references', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('record_type', 50);
            $table->unsignedBigInteger('record_id');
            $table->string('source_system_name', 100);
            $table->string('external_id', 100);
            $table->auditColumns();

            $table->unique(['organization_id', 'source_system_name', 'record_type', 'external_id']);
            $table->index(['record_type', 'record_id']);

            $table->comment('Ids our records have in other systems, so a re-import updates instead of duplicating.');
        });
        Constraint::check('external_references', 'not_for_patients', "record_type <> 'patient'");

        RowLevelSecurity::enable('external_references');
        Stamps::on('external_references');
    }

    public function down(): void
    {
        Schema::dropIfExists('external_references');
    }
};
