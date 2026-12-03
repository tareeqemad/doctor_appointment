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
        Schema::create('progress_note_addenda', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('progress_note_id', 'progress_notes');
            $table->text('body')->comment('encrypted');
            // who added it, and when
            $table->auditColumns();

            $table->comment('Corrections added to a signed progress note.');
        });

        RowLevelSecurity::enable('progress_note_addenda');
        RowLevelSecurity::appendOnly('progress_note_addenda');   // history: rows are added, never changed
        Stamps::on('progress_note_addenda');
    }

    public function down(): void
    {
        Schema::dropIfExists('progress_note_addenda');
    }
};
