<?php

use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('progress_note_addenda', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('progress_note_id', 'progress_notes');
            $table->unsignedBigInteger('specialty_id')->comment('its note\'s specialty, set by the database; decides who may read it');
            $table->text('body')->comment('encrypted');
            // who added it, and when
            $table->auditColumns();

            $table->foreign(['organization_id', 'specialty_id'])->references(['organization_id', 'specialty_id'])->on('organization_specialties')->restrictOnDelete();

            $table->comment('Corrections added to a signed progress note.');
        });

        DB::statement('CREATE TRIGGER progress_note_addenda_take_the_specialty BEFORE INSERT ON progress_note_addenda FOR EACH ROW EXECUTE FUNCTION clinical_pkg.clinical_records_take_the_specialty()');

        RowLevelSecurity::clinical('progress_note_addenda');
        RowLevelSecurity::appendOnly('progress_note_addenda');   // history: rows are added, never changed
        Stamps::on('progress_note_addenda');
    }

    public function down(): void
    {
        Schema::dropIfExists('progress_note_addenda');
    }
};
