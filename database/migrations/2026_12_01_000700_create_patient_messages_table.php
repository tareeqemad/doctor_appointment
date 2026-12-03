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
        // Every SMS/email in or out. SMS bodies carry no health information, only a link.
        Schema::create('patient_messages', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->ulid('ulid')->unique()->comment('how Pulse names a text it reads (TriageText)');
            // covered by (organization_id, patient_id, created_at)
            $table->tenantForeignId('patient_id', 'patients', index: false)->nullable();
            $table->tenantForeignId('task_id', 'tasks')->nullable()->comment('an inbound text: the inbox task it went to (ReceiveText)');
            $table->tenantForeignId('agent_conversation_id', 'agent_conversations')->nullable()->comment('an inbound text Pulse answers: its conversation (TextWithPulse)');
            $table->tenantForeignId('appointment_id', 'appointments')->nullable()->comment('the session a message is about');
            $table->unsignedBigInteger('patient_contact_id')->nullable()->comment('sent to (or from) a guardian: patient_id stays the client\'s');
            $table->string('direction', 10)->comment('inbound | outbound');
            $table->string('channel', 10)->comment('sms | email | voice');
            $table->string('author_type', 15)->comment('patient | staff | agent | system');
            $table->text('body')->comment('encrypted');
            $table->string('status', 15)->comment('queued | sent | delivered | failed | received');
            $table->timestampTz('send_after')->nullable()->comment('queued until then: a text the clinic sends on its own waits out the night (texts_from / texts_until)');
            $table->boolean('must_reach')->default(false)->comment('a decline, a cancellation: if it can\'t be sent, a person calls instead (TextPatient)');
            $table->smallInteger('send_tries')->default(0)->comment('a send the provider put off for now (busy, out of reach) is tried again');
            $table->string('external_message_id', 100)->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampTz('triaged_at')->nullable()->comment('an inbound text: Pulse read it (in its conversation, or for a crisis); a STOP / START / HELP needs no reading: set at once');
            $table->auditColumns();

            $table->index(['organization_id', 'patient_id', 'created_at']);
            // lets reminders and outreach check they name the message's channel
            $table->unique(['organization_id', 'id', 'channel']);
            // the provider's delivery reports and retried webhooks find their message
            $table->index(['external_message_id', 'organization_id']);
            $table->index(['organization_id', 'patient_contact_id']);

            $table->comment('Every text and email to or from a patient. Never edited, only its delivery status.');
        });
        // a guardian taken off the chart: their organization stays (the row is still the clinic's), only the guardian goes (PostgreSQL 15+)
        DB::statement('ALTER TABLE patient_messages ADD CONSTRAINT patient_messages_patient_contact_id_foreign FOREIGN KEY (organization_id, patient_contact_id) REFERENCES patient_contacts (organization_id, id) ON DELETE SET NULL (patient_contact_id)');
        // The queued-texts sender (messages:send-queued) looks only at texts still waiting.
        DB::statement("CREATE INDEX patient_messages_waiting ON patient_messages (organization_id, send_after) WHERE status = 'queued'");
        // Texts Pulse hasn't read yet, oldest first.
        DB::statement("CREATE INDEX patient_messages_to_triage ON patient_messages (organization_id, created_at) WHERE direction = 'inbound' AND triaged_at IS NULL");

        Schema::table('patient_consents', function (Blueprint $table) {
            $table->foreign(['organization_id', 'evidence_patient_message_id'])
                ->references(['organization_id', 'id'])->on('patient_messages')->restrictOnDelete();
        });

        // An outreach attempt that went out as a message has the message's channel.
        Schema::table('follow_up_outreach_attempts', function (Blueprint $table) {
            $table->foreign(['organization_id', 'patient_message_id', 'channel'], 'follow_up_outreach_attempts_patient_message_id_agrees')
                ->references(['organization_id', 'id', 'channel'])->on('patient_messages')->restrictOnDelete();
        });
        Constraint::in('patient_messages', 'direction', ['inbound', 'outbound']);
        Constraint::in('patient_messages', 'channel', ['voice', 'sms', 'email', 'web']);
        Constraint::in('patient_messages', 'author_type', ['patient', 'staff', 'agent', 'system']);
        Constraint::in('patient_messages', 'status', ['queued', 'sent', 'delivered', 'failed', 'received']);
        // Settings → Texting counts this month's texts from the clinic from this index, not the clinic's whole history.
        DB::statement("CREATE INDEX patient_messages_outbound_texts ON patient_messages (organization_id, created_at) WHERE direction = 'outbound' AND channel = 'sms'");

        RowLevelSecurity::enable('patient_messages');
        RowLevelSecurity::appendOnly('patient_messages', ['status', 'sent_at', 'send_after', 'external_message_id', 'triaged_at', 'updated_by_user_id', 'updated_at']);   // history: only what happens later is filled in
        Stamps::on('patient_messages');
    }

    public function down(): void
    {
        Schema::table('patient_consents', function (Blueprint $table) {
            $table->dropForeign('patient_consents_organization_id_evidence_patient_message_id_foreign');
        });
        Schema::table('follow_up_outreach_attempts', function (Blueprint $table) {
            $table->dropForeign('follow_up_outreach_attempts_patient_message_id_agrees');
        });
        Schema::dropIfExists('patient_messages');
    }
};
