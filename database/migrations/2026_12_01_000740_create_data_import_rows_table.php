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
        Schema::create('data_import_rows', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('data_import_id', 'data_imports', 'cascade');
            $table->integer('source_row_number')->comment('line in the uploaded file');
            $table->text('raw_data')->comment('encrypted JSON');
            $table->string('status', 15)->comment('pending | imported | skipped | failed | needs_review');
            $table->text('error_message')->nullable()->comment('encrypted: why the row wasn\'t imported (it can quote the row)');
            $table->string('record_type', 50)->nullable();
            $table->unsignedBigInteger('record_id')->nullable();
            $table->auditColumns();

            $table->unique(['data_import_id', 'source_row_number']);
            $table->index(['data_import_id', 'status']);

            $table->comment('Each row of an import file, checked and then brought in or refused with why.');
        });
        Constraint::in('data_import_rows', 'status', ['pending', 'imported', 'skipped', 'failed', 'needs_review']);

        RowLevelSecurity::enable('data_import_rows');
        Stamps::on('data_import_rows');
    }

    public function down(): void
    {
        Schema::dropIfExists('data_import_rows');
    }
};
