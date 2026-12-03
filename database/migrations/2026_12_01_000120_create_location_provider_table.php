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
        Schema::create('location_provider', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('location_id', 'locations', 'cascade');
            $table->tenantForeignId('provider_id', 'providers', 'cascade');
            $table->auditColumns();

            $table->unique(['location_id', 'provider_id']);

            $table->comment('Where each provider works.');
        });

        RowLevelSecurity::enable('location_provider');
        Stamps::on('location_provider');
    }

    public function down(): void
    {
        Schema::dropIfExists('location_provider');
    }
};
