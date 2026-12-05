<?php

use App\Support\Database\Constraint;
use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A measure's questions, in order. A critical one (PHQ-9's 9th) answered above 0 asks for someone at once. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('measure_items', function (Blueprint $table) {
            $table->id();
            // the unique index below starts with it
            $table->foreignId('measure_id')->constrained('measures')->restrictOnDelete();
            $table->smallInteger('position');
            $table->string('prompt', 300);
            $table->boolean('is_critical')->default(false)->comment('a safety question: answered above 0, the client\'s provider gets an urgent task at once');
            $table->auditColumns();

            $table->unique(['measure_id', 'position']);

            $table->comment('The questions of a measure, in order, as published.');
        });
        Constraint::check('measure_items', 'valid_position', 'position >= 1');

        foreach (require __DIR__.'/data/measures.php' as $code => $measure) {
            $measureId = DB::table('measures')->where('code', $code)->value('id');
            foreach ($measure['items'] as $i => $item) {
                DB::table('measure_items')->insert(['measure_id' => $measureId, 'position' => $i + 1, 'prompt' => $item[0], 'is_critical' => $item['critical'] ?? false]);
            }
        }

        DB::statement('REVOKE INSERT, UPDATE, DELETE, TRUNCATE ON measure_items FROM '.RowLevelSecurity::RUNTIME_ROLE);
        Stamps::on('measure_items');
    }

    public function down(): void
    {
        Schema::dropIfExists('measure_items');
    }
};
