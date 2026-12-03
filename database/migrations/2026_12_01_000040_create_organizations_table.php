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
        Schema::create('organizations', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('name', 150);
            $table->string('legal_name', 200)->nullable();
            $table->string('npi', 10)->nullable();
            $table->text('ein')->nullable()->comment('employer id number, encrypted');
            $table->string('timezone', 64)->comment('default for new locations; each location has its own');
            $table->boolean('is_active')->default(true);
            $table->auditColumns();

            $table->comment('The tenant: one clinic or clinic group. Every tenant row belongs to one.');
        });
        Constraint::check('organizations', 'valid_npi', "npi IS NULL OR npi ~ '^[0-9]{10}$'");

        RowLevelSecurity::enable('organizations', column: 'id');
        Stamps::on('organizations');
    }

    public function down(): void
    {
        Schema::dropIfExists('organizations');
    }
};
