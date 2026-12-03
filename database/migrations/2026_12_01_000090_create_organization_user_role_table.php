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
        Schema::create('organization_user_role', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('organization_user_id', 'organization_user', 'cascade');
            $table->foreignId('role_id')->index()->constrained()->restrictOnDelete();
            $table->tenantForeignId('location_id', 'locations')->nullable()->comment('NULL = every location');
            $table->auditColumns();

            $table->unique(['organization_user_id', 'role_id', 'location_id'])->nullsNotDistinct();

            $table->comment('The roles a member holds, each optionally limited to one location.');
        });
        Constraint::sameOrganization('organization_user_role', 'role_id', 'roles');

        RowLevelSecurity::enable('organization_user_role');
        Stamps::on('organization_user_role');
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_user_role');
    }
};
