<?php

use App\Enums\AgentTool;
use App\Enums\Channel;
use App\Enums\ConversationOutcome;
use App\Enums\ConversationStatus;
use App\Enums\Direction;
use App\Enums\EscalationAction;
use App\Enums\EscalationRuleKind;
use App\Enums\HandoffMode;
use App\Enums\HandoffReason;
use App\Enums\MessageRole;
use App\Enums\TaskPriority;
use App\Enums\ToolCallStatus;
use App\Enums\VerificationMethod;
use App\Support\Database\Constraint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The in-house AI booking agent. Everything it says and does is stored, so
 * "why did the agent do this?" can always be answered.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_conversations', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->ulid('ulid')->unique();
            $table->tenantForeignId('patient_id', 'patients')->nullable();          // NULL until identified
            $table->tenantForeignId('location_id', 'locations')->nullable();
            $table->string('channel', 10);                           // voice | sms | web
            $table->string('direction', 10);                         // inbound | outbound
            $table->char('caller_phone_hash', 64)->nullable();
            $table->string('external_call_id', 100)->nullable();     // telephony vendor id
            $table->string('status', 15);                            // active | ended | handed_off
            $table->string('outcome', 15)->nullable();               // booked | rescheduled | cancelled | answered | handed_off | abandoned
            $table->timestampTz('identity_verified_at')->nullable();
            $table->text('summary')->nullable();                     // encrypted
            $table->string('model', 100);
            $table->foreignId('ai_prompt_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->text('recording_path')->nullable();              // only with call_recording consent
            $table->boolean('is_contained')->nullable();             // finished without a human
            $table->integer('duration_seconds')->nullable();
            $table->integer('cost_cents')->nullable();
            $table->timestampTz('started_at');
            $table->timestampTz('ended_at')->nullable();
            $table->timestampsTz();

            $table->index(['organization_id', 'started_at']);
            $table->index(['organization_id', 'caller_phone_hash']);
        });

        Schema::create('agent_messages', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('agent_conversation_id', 'agent_conversations');
            $table->string('role', 10);                              // patient | agent | staff | system
            $table->text('content');                                 // encrypted
            $table->timestampTz('sent_at');
            $table->timestampsTz();
        });

        Schema::create('agent_tool_calls', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('agent_conversation_id', 'agent_conversations');
            $table->tenantForeignId('api_client_id', 'api_clients');
            $table->string('tool_name', 50);                         // find_slots | hold_slot | book | cancel | reschedule | find_patient | verify_identity | handoff
            $table->text('arguments');                               // encrypted JSON
            $table->text('result')->nullable();                      // encrypted JSON
            $table->string('status', 10);                            // ok | error | denied
            $table->string('idempotency_key', 100)->nullable();
            $table->tenantForeignId('appointment_id', 'appointments')->nullable();
            $table->integer('scheduling_rules_version')->nullable();
            $table->integer('duration_ms')->nullable();
            $table->timestampTz('called_at');
            $table->timestampsTz();
        });

        // Red-flag symptoms and never-automate topics, approved by a clinician.
        Schema::create('agent_escalation_rules', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('rule_kind', 20);                         // red_flag | never_automate | needs_approval
            $table->jsonb('match_definition');
            $table->tenantForeignId('appointment_type_id', 'appointment_types')->nullable();
            $table->string('action', 20);                            // stop_and_911 | warm_transfer | callback | request_approval
            $table->text('script_text')->nullable();
            $table->integer('version')->default(1);
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        // Every handoff is also a task (1:1), so it shows up in the same work queue.
        Schema::create('agent_handoffs', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('agent_conversation_id', 'agent_conversations');
            $table->tenantForeignId('task_id', 'tasks');
            $table->tenantForeignId('agent_escalation_rule_id', 'agent_escalation_rules')->nullable();
            $table->string('handoff_mode', 20);                      // warm_transfer | on_call_transfer | callback | next_business_day
            $table->string('reason_code', 20);                       // red_flag | never_automate | patient_request | identity_failed | needs_approval | tool_error
            $table->string('urgency', 10);
            $table->string('insurance_status', 20)->nullable();
            $table->string('sentiment', 10)->nullable();
            $table->foreignId('accepted_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('accepted_at')->nullable();
            $table->timestampsTz();

            $table->unique('task_id');
        });

        Schema::create('identity_verifications', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('patient_id', 'patients')->nullable();
            $table->tenantForeignId('agent_conversation_id', 'agent_conversations')->nullable();
            $table->unsignedBigInteger('patient_access_token_id')->nullable();       // FK added by the links migration
            $table->string('method', 15);                            // name_and_dob | sms_code | staff
            $table->boolean('is_successful');
            $table->timestampTz('attempted_at');
            $table->timestampsTz();

            $table->index(['organization_id', 'patient_access_token_id']);
        });

        Schema::create('agent_conversation_reviews', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('agent_conversation_id', 'agent_conversations', 'cascade');
            $table->foreignId('reviewed_by_user_id')->constrained('users')->restrictOnDelete();
            $table->smallInteger('score');                           // 1..5
            $table->string('issue_type', 30)->nullable();
            $table->text('notes')->nullable();
            $table->timestampTz('reviewed_at');
            $table->timestampsTz();
        });

        foreach (['appointments', 'follow_up_outreach_attempts'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->foreign(['organization_id', 'agent_conversation_id'])
                    ->references(['organization_id', 'id'])->on('agent_conversations')->restrictOnDelete();
                $table->index(['organization_id', 'agent_conversation_id']);
            });
        }

        Constraint::enum('agent_conversations', 'channel', Channel::class);
        Constraint::enum('agent_conversations', 'direction', Direction::class);
        Constraint::enum('agent_conversations', 'status', ConversationStatus::class);
        Constraint::enum('agent_conversations', 'outcome', ConversationOutcome::class);
        Constraint::sameOrganization('agent_conversations', 'ai_prompt_id', 'ai_prompts');
        Constraint::enum('agent_messages', 'role', MessageRole::class);
        Constraint::enum('agent_tool_calls', 'tool_name', AgentTool::class);
        Constraint::enum('agent_tool_calls', 'status', ToolCallStatus::class);
        Constraint::enum('agent_escalation_rules', 'rule_kind', EscalationRuleKind::class);
        Constraint::enum('agent_escalation_rules', 'action', EscalationAction::class);
        Constraint::enum('agent_handoffs', 'handoff_mode', HandoffMode::class);
        Constraint::enum('agent_handoffs', 'reason_code', HandoffReason::class);
        Constraint::enum('agent_handoffs', 'urgency', TaskPriority::class);
        Constraint::enum('identity_verifications', 'method', VerificationMethod::class);
        Constraint::check('agent_conversation_reviews', 'valid_score', 'score BETWEEN 1 AND 5');
    }

    public function down(): void
    {
        foreach (['appointments', 'follow_up_outreach_attempts'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropForeign(['organization_id', 'agent_conversation_id']);
                $table->dropIndex(['organization_id', 'agent_conversation_id']);
            });
        }

        Schema::dropIfExists('agent_conversation_reviews');
        Schema::dropIfExists('identity_verifications');
        Schema::dropIfExists('agent_handoffs');
        Schema::dropIfExists('agent_escalation_rules');
        Schema::dropIfExists('agent_tool_calls');
        Schema::dropIfExists('agent_messages');
        Schema::dropIfExists('agent_conversations');
    }
};
