<?php

use App\Support\Database\Constraint;
use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The answers every question of a measure offers, and the points each is worth (PHQ-9: Not at all 0 … Nearly every day 3). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('measure_choices', function (Blueprint $table) {
            $table->id();
            // the unique indexes below start with it
            $table->foreignId('measure_id')->constrained('measures')->restrictOnDelete();
            $table->smallInteger('points');
            $table->string('label', 60);
            $table->auditColumns();

            $table->unique(['measure_id', 'points']);
            $table->unique(['measure_id', 'label']);

            $table->comment('The answers a measure\'s questions offer and their points, as published.');
        });
        Constraint::check('measure_choices', 'valid_points', 'points >= 0');

        foreach (require __DIR__.'/data/measures.php' as $code => $measure) {
            $measureId = DB::table('measures')->where('code', $code)->value('id');
            foreach ($measure['choices'] as $points => $label) {
                DB::table('measure_choices')->insert(['measure_id' => $measureId, 'points' => $points, 'label' => $label]);
            }
        }

        DB::statement('REVOKE INSERT, UPDATE, DELETE, TRUNCATE ON measure_choices FROM '.RowLevelSecurity::RUNTIME_ROLE);
        Stamps::on('measure_choices');
    }

    public function down(): void
    {
        Schema::dropIfExists('measure_choices');
    }
};
