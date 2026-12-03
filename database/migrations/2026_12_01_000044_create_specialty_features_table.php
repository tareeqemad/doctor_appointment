<?php

use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** specialty code => the features only it brings */
    private const FEATURES = [
        'behavioral_health' => ['seeing_together'],
    ];

    public function up(): void
    {
        Schema::create('specialty_features', function (Blueprint $table) {
            $table->id();
            $table->foreignId('specialty_id')->constrained()->cascadeOnDelete();
            $table->string('feature', 30);
            $table->auditColumns();

            $table->foreign('feature')->references('code')->on('features')->cascadeOnUpdate()->restrictOnDelete();
            $table->unique(['specialty_id', 'feature']);
            $table->index('feature');

            $table->comment('Features that belong to a specialty: a clinic has one only when it offers one of its specialties.');
        });

        foreach (self::FEATURES as $specialty => $features) {
            $specialtyId = DB::table('specialties')->where('code', $specialty)->value('id');
            DB::table('specialty_features')->insert(array_map(fn (string $feature) => ['specialty_id' => $specialtyId, 'feature' => $feature], $features));
        }

        DB::statement('REVOKE INSERT, UPDATE, DELETE, TRUNCATE ON specialty_features FROM '.RowLevelSecurity::RUNTIME_ROLE);   // kept by the platform: clinics only read it
        Stamps::on('specialty_features');
    }

    public function down(): void
    {
        Schema::dropIfExists('specialty_features');
    }
};
