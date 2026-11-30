<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patients', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();              // public identifier used in URLs
            // TODO: organization_id + RLS policy once multi-tenancy lands (see docs/CONVENTIONS.md §5)
            $table->string('mrn', 20)->unique();         // medical record number
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('preferred_name', 100)->nullable();
            $table->date('date_of_birth');
            $table->string('sex_at_birth', 20)->default('unknown');
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('status', 20)->default('active')->index();
            $table->timestampsTz();
            $table->softDeletesTz();                     // clinical records are never hard-deleted

            $table->index(['last_name', 'first_name']);
            $table->index('date_of_birth');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patients');
    }
};
