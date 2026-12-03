<?php

use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // organization_id NULL = built-in role offered to every organization.
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->string('slug', 100);
            $table->jsonb('permissions')->comment('["appointments.book", "tasks.claim"]');
            $table->boolean('is_system')->default(false);
            $table->auditColumns();

            $table->unique(['organization_id', 'slug'])->nullsNotDistinct();

            $table->comment('What a member may do (front desk, provider, admin...). Built-in roles are shared; a clinic can add its own.');
        });

        RowLevelSecurity::enable('roles', allowsSharedRows: true);   // organization_id NULL: a row every clinic reads, none writes
        Stamps::on('roles');
    }

    public function down(): void
    {
        Schema::dropIfExists('roles');
    }
};
