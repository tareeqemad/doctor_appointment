<?php

use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Standard questionnaires a client fills in and the app scores (PHQ-9, GAD-7): their wording and scoring
 * are the instrument's, so the platform keeps them, the same for every clinic, read from data/measures.php.
 * Each clinic sends one as a form (form_templates.measure_id). A measure retired is set inactive, never
 * deleted, so the scores already given still read.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('measures', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique()->comment('phq9, gad7');
            $table->string('name', 30)->comment('as clinicians write it: PHQ-9');
            $table->string('screens_for', 60)->comment('what it screens for, in a word or two: depression');
            $table->string('instructions', 500)->comment('what the client reads before the questions');
            $table->foreignId('specialty_id')->constrained('specialties')->restrictOnDelete()->comment('its scores are clinical records of this specialty');
            $table->boolean('is_active')->default(true);
            $table->auditColumns();

            $table->comment('Standard questionnaires scored by the app (PHQ-9, GAD-7). Shared by every clinic, kept by the platform.');
        });

        foreach (require __DIR__.'/data/measures.php' as $code => $measure) {
            DB::table('measures')->insert([
                'code' => $code,
                'name' => $measure['name'],
                'screens_for' => $measure['screens_for'],
                'instructions' => $measure['instructions'],
                'specialty_id' => DB::table('specialties')->where('code', $measure['specialty'])->value('id'),
            ]);
        }

        DB::statement('REVOKE INSERT, UPDATE, DELETE, TRUNCATE ON measures FROM '.RowLevelSecurity::RUNTIME_ROLE);   // kept by the platform: clinics only read it
        Stamps::on('measures');
    }

    public function down(): void
    {
        Schema::dropIfExists('measures');
    }
};
