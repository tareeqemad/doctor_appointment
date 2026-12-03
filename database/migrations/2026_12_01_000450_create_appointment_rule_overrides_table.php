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
        Schema::create('appointment_rule_overrides', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('appointment_id', 'appointments', 'cascade');
            $table->string('rule_code', 40)->comment('block_type | max_per_period | min_notice | overbook | payer_not_accepted');
            $table->tenantForeignId('scheduling_rule_id', 'scheduling_rules')->nullable();
            $table->string('override_reason', 255);
            $table->auditColumns();

            $table->comment('A booking rule staff chose to break, always recorded. The agent never can.');
        });

        Constraint::in('appointment_rule_overrides', 'rule_code', ['block_type', 'max_per_period', 'min_notice', 'overbook', 'payer_not_accepted']);
        Constraint::check('appointment_rule_overrides', 'rule_names_its_code', "scheduling_rule_id IS NULL OR rule_code = 'max_per_period'");

        RowLevelSecurity::enable('appointment_rule_overrides');
        Stamps::on('appointment_rule_overrides');
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_rule_overrides');
    }
};
