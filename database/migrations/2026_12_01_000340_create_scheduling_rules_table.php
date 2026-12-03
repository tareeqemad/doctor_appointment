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
        Schema::create('scheduling_rules', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('provider_id', 'providers')->nullable()->comment('NULL = whole organization');
            $table->tenantForeignId('appointment_type_id', 'appointment_types')->nullable();
            $table->string('rule_type', 40)->comment('max_per_period | only_between | not_after | min_gap');
            $table->smallInteger('max_count')->nullable();
            $table->string('per_period', 10)->nullable()->comment('session | day | week');
            $table->jsonb('params')->default('{}');
            $table->boolean('is_active')->default(true);
            $table->auditColumns();

            $table->comment('Rules across blocks, such as at most three new patients a day.');
        });
        Constraint::in('scheduling_rules', 'rule_type', ['max_per_period', 'only_between', 'not_after', 'min_gap']);
        Constraint::in('scheduling_rules', 'per_period', ['session', 'day', 'week']);

        RowLevelSecurity::enable('scheduling_rules');
        Stamps::on('scheduling_rules');
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduling_rules');
    }
};
