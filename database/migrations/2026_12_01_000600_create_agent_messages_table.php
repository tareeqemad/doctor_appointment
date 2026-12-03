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
        Schema::create('agent_messages', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('agent_conversation_id', 'agent_conversations');
            $table->string('speaker', 10)->comment('patient | agent | staff | system (Pulse\'s tool results)');
            $table->text('content')->comment('encrypted: what was said (\'\' for a turn that only used tools)');
            $table->text('blocks')->nullable()->comment('encrypted JSON: Pulse in Vistora (texts): the model\'s turn as sent, replayed unchanged (TextWithPulse)');
            $table->auditColumns();

            $table->comment('What was said in an agent conversation, in order. Never edited.');
        });
        Constraint::in('agent_messages', 'speaker', ['patient', 'agent', 'staff', 'system']);

        RowLevelSecurity::enable('agent_messages');
        RowLevelSecurity::appendOnly('agent_messages');   // history: rows are added, never changed
        Stamps::on('agent_messages');
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_messages');
    }
};
