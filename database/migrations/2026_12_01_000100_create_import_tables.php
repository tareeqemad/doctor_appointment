<?php

use App\Support\Database\Constraint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Importing from each clinic's legacy program, driven by saved mappings instead of code per vendor.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('data_imports', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('source_system_name', 100);
            $table->string('entity', 30);                            // patients | appointments | insurance_policies | providers
            $table->text('file_path');                                 // encrypted: the file's name (it can be a client's)
            $table->string('status', 15);                            // uploaded | mapping | validating | importing | done | failed
            $table->jsonb('settings')->nullable();                   // what the import was told: a calendar's provider, location, default type, how, whether to remind
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->auditColumns();
        });

        Schema::create('data_import_rows', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('data_import_id', 'data_imports', 'cascade');
            $table->integer('source_row_number');                    // line in the uploaded file
            $table->text('raw_data');                                // encrypted JSON
            $table->string('status', 15);                            // pending | imported | skipped | failed | needs_review
            $table->text('error_message')->nullable();               // encrypted: why the row wasn't imported (it can quote the row)
            $table->string('record_type', 50)->nullable();
            $table->unsignedBigInteger('record_id')->nullable();
            $table->auditColumns();

            $table->unique(['data_import_id', 'source_row_number']);
            $table->index(['data_import_id', 'status']);
        });

        // "Pt Name" in the old program → first_name / last_name.
        Schema::create('import_column_mappings', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('source_system_name', 100);
            $table->string('entity', 30);
            $table->string('source_column', 100);
            $table->string('target_field', 100);
            $table->string('transform', 50)->nullable();             // date_mdy | phone_e164 | upper | split_name
            $table->auditColumns();

            $table->unique(['organization_id', 'source_system_name', 'entity', 'source_column']);
        });

        // "Dr. Smith" → provider ulid, "FU" → follow_up type.
        Schema::create('import_value_mappings', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('source_system_name', 100);
            $table->string('field', 30);                             // provider | appointment_type | payer | status | location
            $table->string('source_value', 150);
            $table->string('target_value', 150);
            $table->auditColumns();

            $table->unique(['organization_id', 'source_system_name', 'field', 'source_value']);
        });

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
        });

        Constraint::in('data_imports', 'entity', ['patients', 'appointments', 'insurance_policies', 'providers']);
        Constraint::in('data_imports', 'status', ['uploaded', 'mapping', 'validating', 'importing', 'done', 'failed']);
        Constraint::in('data_import_rows', 'status', ['pending', 'imported', 'skipped', 'failed', 'needs_review']);
        Constraint::in('import_column_mappings', 'entity', ['patients', 'appointments', 'insurance_policies', 'providers']);
        Constraint::in('import_column_mappings', 'transform', ['date_mdy', 'phone_e164', 'upper', 'split_name']);
        Constraint::in('import_value_mappings', 'field', ['provider', 'appointment_type', 'payer', 'status', 'location']);
        Constraint::check('external_references', 'not_for_patients', "record_type <> 'patient'");
    }

    public function down(): void
    {
        Schema::dropIfExists('external_references');
        Schema::dropIfExists('import_value_mappings');
        Schema::dropIfExists('import_column_mappings');
        Schema::dropIfExists('data_import_rows');
        Schema::dropIfExists('data_imports');
    }
};
