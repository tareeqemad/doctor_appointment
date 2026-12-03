<?php

use App\Support\Database\Constraint;
use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->ulid('ulid')->unique();
            $table->string('name', 150);
            $table->string('address_line1', 200)->nullable();
            $table->string('address_line2', 200)->nullable();
            $table->string('city', 100)->nullable();
            $table->char('state', 2)->nullable();
            $table->string('postal_code', 10)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('timezone', 64)->comment('IANA, e.g. America/New_York');
            $table->boolean('is_active')->default(true);
            $table->auditColumns();

            $table->unique(['organization_id', 'name']);

            $table->comment('A physical site of a clinic, with its address and time zone.');
        });
        Constraint::check('locations', 'valid_state', "state IS NULL OR state ~ '^[A-Z]{2}$'");

        RowLevelSecurity::enable('locations');
        Stamps::on('locations');
    }

    public function down(): void
    {
        Schema::dropIfExists('locations');
    }
};
