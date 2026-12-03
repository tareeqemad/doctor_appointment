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
        Schema::create('follow_up_outreach_attempts', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('follow_up_request_id', 'follow_up_requests', 'cascade');
            $table->string('channel', 10);
            $table->string('outcome', 20)->comment('reached | no_answer | left_message | declined | booked');
            $table->string('attempted_by_type', 15)->comment('staff | agent | system');
            // FK added by the agent migration
            $table->unsignedBigInteger('agent_conversation_id')->nullable();
            // FK added by the links migration
            $table->unsignedBigInteger('patient_message_id')->nullable();
            $table->auditColumns();

            $table->index(['organization_id', 'patient_message_id']);

            $table->comment('Each try at reaching a patient about a follow-up.');
        });
        Constraint::in('follow_up_outreach_attempts', 'channel', ['voice', 'sms', 'email', 'web']);
        Constraint::in('follow_up_outreach_attempts', 'outcome', ['reached', 'no_answer', 'left_message', 'declined', 'booked']);
        Constraint::in('follow_up_outreach_attempts', 'attempted_by_type', ['staff', 'agent', 'patient_link', 'system']);

        RowLevelSecurity::enable('follow_up_outreach_attempts');
        Stamps::on('follow_up_outreach_attempts');
    }

    public function down(): void
    {
        Schema::dropIfExists('follow_up_outreach_attempts');
    }
};
