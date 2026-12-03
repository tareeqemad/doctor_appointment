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
        Schema::create('appointment_type_provider', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('appointment_type_id', 'appointment_types', 'cascade');
            $table->tenantForeignId('provider_id', 'providers', 'cascade');
            $table->smallInteger('duration_minutes')->nullable()->comment('NULL = type default');
            $table->auditColumns();

            $table->unique(['appointment_type_id', 'provider_id']);

            $table->comment('Which provider offers which appointment type.');
        });
        Constraint::check('appointment_type_provider', 'positive_duration', 'duration_minutes IS NULL OR duration_minutes > 0');

        RowLevelSecurity::enable('appointment_type_provider');
        Stamps::on('appointment_type_provider');
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_type_provider');
    }
};
