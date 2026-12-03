<?php

use App\Support\Database\Constraint;
use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One-time codes, to prove someone holds a phone: the phone on a chart (a call, a callback), or
        // the number a patient gives on the online booking page (before any chart is made). Only a hash
        // is kept; a code is good for a few minutes and a few tries.
        Schema::create('verification_codes', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('patient_id', 'patients')->nullable()->comment('the chart whose phone it went to (a call or a callback)');
            $table->tenantForeignId('agent_conversation_id', 'agent_conversations', 'cascade')->nullable();
            $table->tenantForeignId('task_id', 'tasks', 'cascade')->nullable();
            $table->char('phone_hash', 64)->nullable()->comment('online booking: the number it went to (blind index), no chart yet');
            $table->char('code_hash', 64);
            $table->timestampTz('expires_at');
            $table->smallInteger('attempts')->default(0);
            $table->timestampTz('verified_at')->nullable();
            $table->auditColumns();

            // codes per number per hour (SendBookingCode)
            $table->index(['organization_id', 'phone_hash', 'created_at']);

            $table->comment('One-time codes texted to the phone on a chart (hash only), for one call or callback.');
        });
        // the booking page's codes per clinic per hour and day (SendBookingCode)
        DB::statement('CREATE INDEX verification_codes_online_by_time ON verification_codes (organization_id, created_at) WHERE phone_hash IS NOT NULL');
        Constraint::check('verification_codes', 'one_subject', 'num_nonnulls(agent_conversation_id, task_id, phone_hash) = 1');   // a call, a callback, or a number online
        Constraint::check('verification_codes', 'chart_code_names_chart', 'phone_hash IS NOT NULL OR patient_id IS NOT NULL');

        RowLevelSecurity::enable('verification_codes');
        Stamps::on('verification_codes');
    }

    public function down(): void
    {
        Schema::dropIfExists('verification_codes');
    }
};
