<?php

use App\Support\Database\Constraint;
use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a measure's total means: its severity bands (PHQ-9: 0–4 minimal … 20–27 severe), from the lowest
 * (level 1) up. A score keeps the band it was given, so bands changed later never rewrite the past.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('measure_bands', function (Blueprint $table) {
            $table->id();
            // the unique index below starts with it
            $table->foreignId('measure_id')->constrained('measures')->restrictOnDelete();
            $table->smallInteger('level')->comment('1 for the lowest band, up');
            $table->smallInteger('min_score');
            $table->smallInteger('max_score');
            $table->string('label', 40);
            $table->auditColumns();

            $table->unique(['measure_id', 'level']);

            $table->comment('The severity bands of a measure\'s total score, as published.');
        });
        Constraint::check('measure_bands', 'valid_range', 'min_score >= 0 AND max_score >= min_score AND level >= 1');

        foreach (require __DIR__.'/data/measures.php' as $code => $measure) {
            $measureId = DB::table('measures')->where('code', $code)->value('id');
            foreach ($measure['bands'] as $i => [$min, $max, $label]) {
                DB::table('measure_bands')->insert(['measure_id' => $measureId, 'level' => $i + 1, 'min_score' => $min, 'max_score' => $max, 'label' => $label]);
            }
        }

        DB::statement('REVOKE INSERT, UPDATE, DELETE, TRUNCATE ON measure_bands FROM '.RowLevelSecurity::RUNTIME_ROLE);
        Stamps::on('measure_bands');
    }

    public function down(): void
    {
        Schema::dropIfExists('measure_bands');
    }
};
