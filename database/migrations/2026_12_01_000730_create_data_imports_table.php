<?php

use App\Support\Database\Constraint;
use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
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
            $table->string('entity', 30)->comment('patients | appointments | insurance_policies | providers');
            $table->text('file_path')->comment('encrypted: the file\'s name (it can be a client\'s)');
            $table->string('status', 15)->comment('uploaded | mapping | validating | importing | done | failed');
            $table->jsonb('settings')->nullable()->comment('what the import was told: a calendar\'s provider, location, default type, how, whether to remind');
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->auditColumns();

            $table->comment('A file of patients or visits brought in from another program.');
        });

        Constraint::in('data_imports', 'entity', ['patients', 'appointments', 'insurance_policies', 'providers']);
        Constraint::in('data_imports', 'status', ['uploaded', 'mapping', 'validating', 'importing', 'done', 'failed']);

        RowLevelSecurity::enable('data_imports');
        Stamps::on('data_imports');
    }

    public function down(): void
    {
        Schema::dropIfExists('data_imports');
    }
};
