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
        Schema::create('agent_tool_calls', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('agent_conversation_id', 'agent_conversations');
            $table->tenantForeignId('api_client_id', 'api_clients')->nullable()->comment('NULL: Pulse inside Vistora (texts), no API token');
            $table->string('tool_name', 50)->comment('AgentTool: clinic_info | find_patient | verify_identity | list_visits | find_slots | hold_slot | confirm_hold | book | cancel | reschedule | handoff');
            $table->text('arguments')->comment('encrypted JSON');
            $table->text('result')->nullable()->comment('encrypted JSON');
            $table->string('status', 10)->nullable()->comment('ok | error | denied (NULL while the call runs)');
            $table->tenantForeignId('appointment_id', 'appointments')->nullable();
            $table->integer('duration_ms')->nullable();
            $table->auditColumns();

            $table->comment('Each action the agent took in a conversation (searched times, booked...) and its result.');
        });
        Constraint::in('agent_tool_calls', 'tool_name', ['clinic_info', 'find_patient', 'verify_identity', 'send_code', 'check_code', 'list_visits', 'find_slots', 'hold_slot', 'confirm_hold', 'book', 'cancel', 'reschedule', 'handoff']);
        Constraint::in('agent_tool_calls', 'status', ['ok', 'error', 'denied']);

        RowLevelSecurity::enable('agent_tool_calls');
        RowLevelSecurity::appendOnly('agent_tool_calls', ['status', 'result', 'appointment_id', 'duration_ms', 'updated_by_user_id', 'updated_at']);   // history: only what happens later is filled in
        Stamps::on('agent_tool_calls');
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_tool_calls');
    }
};
