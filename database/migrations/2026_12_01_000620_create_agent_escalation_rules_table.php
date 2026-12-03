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
        // Red-flag symptoms and never-automate topics, approved by a clinician.
        Schema::create('agent_escalation_rules', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->ulid('ulid')->unique();
            $table->string('name', 100)->comment('Suicide or self-harm');
            $table->string('rule_type', 20)->comment('red_flag | never_automate | needs_approval');
            $table->jsonb('match_definition')->comment('{"description": …, "examples": [what callers say]}');
            $table->tenantForeignId('appointment_type_id', 'appointment_types')->nullable();
            $table->string('action', 20)->comment('stop_and_911 | warm_transfer | callback | request_approval');
            $table->text('script_text')->nullable();
            $table->integer('version')->default(1);
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->auditColumns();

            $table->comment('Topics and red flags the agent hands to a person, approved by a clinician.');
        });
        Constraint::in('agent_escalation_rules', 'rule_type', ['red_flag', 'never_automate', 'needs_approval']);
        Constraint::in('agent_escalation_rules', 'action', ['stop_and_911', 'warm_transfer', 'callback', 'request_approval']);

        RowLevelSecurity::enable('agent_escalation_rules');
        Stamps::on('agent_escalation_rules');
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_escalation_rules');
    }
};
