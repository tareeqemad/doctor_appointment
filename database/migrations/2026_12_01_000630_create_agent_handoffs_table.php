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
        // Every handoff lands on a task in the work queue; a caller who calls again before it is done
        // adds their handoff to the same task (merged on the patient or the callback number).
        Schema::create('agent_handoffs', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('agent_conversation_id', 'agent_conversations');
            $table->tenantForeignId('task_id', 'tasks');
            $table->tenantForeignId('agent_escalation_rule_id', 'agent_escalation_rules')->nullable();
            $table->string('handoff_mode', 20)->comment('warm_transfer | on_call_transfer | callback | next_business_day');
            $table->string('reason_code', 20)->comment('red_flag | never_automate | patient_request | identity_failed | needs_approval | tool_error');
            $table->string('insurance_status', 20)->nullable();
            $table->string('sentiment', 10)->nullable();
            $table->foreignId('accepted_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('accepted_at')->nullable();
            // task_id is indexed by tenantForeignId; a caller who calls again adds a handoff to the same task
            $table->auditColumns();

            $table->comment('A conversation the agent handed to staff, and the task that carries it.');
        });
        Constraint::in('agent_handoffs', 'handoff_mode', ['warm_transfer', 'on_call_transfer', 'callback', 'next_business_day']);
        Constraint::in('agent_handoffs', 'reason_code', ['red_flag', 'never_automate', 'patient_request', 'identity_failed', 'needs_approval', 'tool_error']);

        RowLevelSecurity::enable('agent_handoffs');
        Stamps::on('agent_handoffs');
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_handoffs');
    }
};
