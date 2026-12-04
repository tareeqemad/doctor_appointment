<?php

use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The lines of care a clinic can offer (docs/DATABASE.md, Specialties). Data, not code: a new specialty
 * is a new row here, and what it unlocks is rows in specialty_features.
 */
return new class extends Migration
{
    /** code => [name, is_sensitive] */
    private const SPECIALTIES = [
        'behavioral_health' => ['Behavioral health', true],
        'primary_care' => ['Primary care', false],
        'pediatrics' => ['Pediatrics', false],
        'ophthalmology' => ['Eye care', false],
        'cardiology' => ['Cardiology', false],
        'dermatology' => ['Dermatology', false],
    ];

    public function up(): void
    {
        Schema::create('specialties', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique()->comment('behavioral_health, ophthalmology');
            $table->string('name', 60);
            $table->boolean('is_sensitive')->default(false)->comment('its clinical records are seen only by clinicians of this specialty (clinical_pkg.visible_specialties)');
            $table->auditColumns();

            $table->comment('The lines of care a clinic can offer (behavioral health, eye care, cardiology...). Shared by every clinic.');
        });

        DB::table('specialties')->insert(collect(self::SPECIALTIES)
            ->map(fn (array $specialty, string $code) => ['code' => $code, 'name' => $specialty[0], 'is_sensitive' => $specialty[1]])
            ->values()->all());

        DB::statement('REVOKE INSERT, UPDATE, DELETE, TRUNCATE ON specialties FROM '.RowLevelSecurity::RUNTIME_ROLE);   // kept by the platform: clinics only read it
        Stamps::on('specialties');
    }

    public function down(): void
    {
        Schema::dropIfExists('specialties');
    }
};
