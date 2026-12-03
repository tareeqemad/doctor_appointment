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
        Schema::create('identity_verifications', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('patient_id', 'patients')->nullable();
            $table->tenantForeignId('agent_conversation_id', 'agent_conversations')->nullable();
            $table->tenantForeignId('task_id', 'tasks')->nullable()->comment('a check the front desk made on a callback');
            // FK added by the links migration
            $table->unsignedBigInteger('patient_access_token_id')->nullable();
            $table->string('method', 15)->comment('name_and_dob | sms_code | staff');
            $table->boolean('is_successful');
            $table->jsonb('risk_signals')->nullable()->comment('RiskSignal values seen when it passed');
            $table->auditColumns();

            $table->index(['organization_id', 'patient_access_token_id']);

            $table->comment('How a caller proved who they are before the agent shared or changed anything.');
        });
        Constraint::in('identity_verifications', 'method', ['name_and_dob', 'sms_code', 'staff']);

        RowLevelSecurity::enable('identity_verifications');
        Stamps::on('identity_verifications');
    }

    public function down(): void
    {
        Schema::dropIfExists('identity_verifications');
    }
};
