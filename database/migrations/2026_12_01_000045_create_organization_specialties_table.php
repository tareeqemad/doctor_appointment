<?php

use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The specialties a clinic offers. Everything tied to a specialty inside a clinic (its providers, visit
 * types, clinical records) points here through (organization_id, specialty_id), so the database itself
 * keeps a clinic to the specialties it offers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_specialties', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->foreignId('specialty_id')->constrained()->restrictOnDelete();
            $table->auditColumns();

            $table->unique(['organization_id', 'specialty_id']);

            $table->comment('The specialties a clinic offers: one, or several for a group practice.');
        });

        RowLevelSecurity::enable('organization_specialties');
        Stamps::on('organization_specialties');
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_specialties');
    }
};
