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
        // created_at is when the call or chat started.
        Schema::create('agent_conversations', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->ulid('ulid')->unique();
            $table->tenantForeignId('patient_id', 'patients')->nullable()->comment('NULL until identified');
            $table->tenantForeignId('location_id', 'locations')->nullable();
            $table->tenantForeignId('organization_phone_number_id', 'organization_phone_numbers')->nullable()->comment('the number dialled or texted');
            $table->string('channel', 10)->comment('voice | sms | web');
            $table->string('direction', 10)->comment('inbound | outbound');
            $table->char('caller_phone_hash', 64)->nullable();
            $table->text('reply_to')->nullable()->comment('encrypted E.164: a text conversation, the number Pulse answers');
            $table->text('caller_name')->nullable()->comment('encrypted: the name the caller gave (not verified)');
            $table->char('caller_attestation', 1)->nullable()->comment('STIR/SHAKEN from the phone company: A (number confirmed) | B | C; NULL = none');
            $table->string('external_call_id', 100)->nullable()->comment('telephony vendor id');
            $table->string('status', 15)->comment('active | ended');
            $table->string('outcome', 15)->nullable()->comment('booked | rescheduled | cancelled | answered | handed_off | abandoned');
            $table->text('summary')->nullable()->comment('encrypted');
            $table->string('llm_model', 100);
            $table->foreignId('ai_prompt_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->text('recording_path')->nullable()->comment('only with call_recording consent');
            $table->integer('cost_cents')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->auditColumns();

            $table->index(['organization_id', 'created_at']);
            $table->index(['organization_id', 'caller_phone_hash']);

            $table->comment('A call or text conversation the AI agent had, from start to end, and how it ended.');
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->foreign(['organization_id', 'agent_conversation_id'])
                ->references(['organization_id', 'id'])->on('agent_conversations')->restrictOnDelete();
            $table->index(['organization_id', 'agent_conversation_id']);
        });

        Schema::table('follow_up_outreach_attempts', function (Blueprint $table) {
            $table->foreign(['organization_id', 'agent_conversation_id'])
                ->references(['organization_id', 'id'])->on('agent_conversations')->restrictOnDelete();
            $table->index(['organization_id', 'agent_conversation_id']);
        });

        Constraint::in('agent_conversations', 'channel', ['voice', 'sms', 'email', 'web']);
        Constraint::in('agent_conversations', 'direction', ['inbound', 'outbound']);
        Constraint::in('agent_conversations', 'status', ['active', 'ended']);
        Constraint::in('agent_conversations', 'outcome', ['booked', 'rescheduled', 'cancelled', 'answered', 'handed_off', 'abandoned']);
        Constraint::sameOrganization('agent_conversations', 'ai_prompt_id', 'ai_prompts');
        Constraint::check('agent_conversations', 'ended_has_time', "status <> 'ended' OR ended_at IS NOT NULL");
        Constraint::in('agent_conversations', 'caller_attestation', ['A', 'B', 'C']);

        /**
         * A number that belongs to one location decides the conversation's location: the database fills it
         * in and refuses a different one. A whole-clinic number (no location) and web chats leave it to the
         * caller's choice. A composite foreign key can't say this, because the number's location may be NULL.
         */
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION agent_pkg.agent_conversations_number_location() RETURNS trigger LANGUAGE plpgsql SET search_path = public AS $$
            DECLARE
                number_location_id bigint;
            BEGIN
                SELECT location_id INTO number_location_id FROM organization_phone_numbers WHERE id = NEW.organization_phone_number_id;

                IF number_location_id IS NULL THEN
                    RETURN NEW;
                ELSIF NEW.location_id IS NULL THEN
                    NEW.location_id := number_location_id;
                ELSIF NEW.location_id <> number_location_id THEN
                    RAISE EXCEPTION 'The conversation came in on a number of location %, not %', number_location_id, NEW.location_id
                        USING ERRCODE = 'check_violation';
                END IF;

                RETURN NEW;
            END $$
        SQL);
        DB::statement("COMMENT ON FUNCTION agent_pkg.agent_conversations_number_location IS 'Trigger: a conversation takes its location from the clinic number that was called or texted.'");

        DB::statement('CREATE TRIGGER agent_conversations_number_location BEFORE INSERT OR UPDATE OF organization_phone_number_id, location_id ON agent_conversations FOR EACH ROW EXECUTE FUNCTION agent_pkg.agent_conversations_number_location()');

        RowLevelSecurity::enable('agent_conversations');
        Stamps::on('agent_conversations');
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropForeign('appointments_organization_id_agent_conversation_id_foreign');
            $table->dropIndex('appointments_organization_id_agent_conversation_id_index');
        });
        Schema::table('follow_up_outreach_attempts', function (Blueprint $table) {
            $table->dropForeign('follow_up_outreach_attempts_organization_id_agent_conversation_id_foreign');
            $table->dropIndex('follow_up_outreach_attempts_organization_id_agent_conversation_id_index');
        });
        Schema::dropIfExists('agent_conversations');
        DB::statement('DROP FUNCTION IF EXISTS agent_pkg.agent_conversations_number_location()');
    }
};
