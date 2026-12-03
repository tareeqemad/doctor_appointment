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
        Schema::create('organization_user', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->foreignId('user_id')->index()->constrained()->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestampTz('invited_at')->nullable();
            $table->timestampTz('joined_at')->nullable();
            $table->auditColumns();

            $table->unique(['organization_id', 'user_id']);

            $table->comment('Membership: a user working for an organization, active or not.');
        });

        RowLevelSecurity::enable('organization_user');
        Stamps::on('organization_user');
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_user');
    }
};
