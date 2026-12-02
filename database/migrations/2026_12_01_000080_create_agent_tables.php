<?php

use App\Support\Database\Constraint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The in-house AI booking agent. Everything it says and does is stored, so
 * "why did the agent do this?" can always be answered.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Clinic phone numbers. The number a patient dialled or texted tells us which clinic (and site) it is,
        // before any clinic is known: see tenant_for_inbound_number() in the RLS migration.
        Schema::create('clinic_phone_numbers', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('location_id', 'locations')->nullable();   // NULL = the whole clinic
            $table->string('number', 16)->unique();                  // E.164, e.g. +15550101234
            $table->boolean('can_receive_calls')->default(true);
            $table->boolean('can_receive_sms')->default(true);
            $table->boolean('is_active')->default(true);
            $table->string('provider_sid', 34)->nullable();          // the number's id at the clinic's provider (Twilio PN…)
            $table->auditColumns();
        });

        // The clinic's own account at its texting provider (Twilio): texts go from it, billed to it. The
        // secret is encrypted and never leaves the server. status: off (being set up) | on | paused (the
        // provider stopped sending: why in paused_reason, checked again until it sends).
        Schema::create('clinic_messaging_accounts', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('provider', 20)->default('twilio');
            $table->string('account_sid', 34);
            $table->text('auth_token');                              // encrypted
            $table->string('account_name', 100)->nullable();
            $table->tenantForeignId('phone_number_id', 'clinic_phone_numbers')->nullable();   // the number texts go from
            $table->string('status', 10)->default('off');
            $table->string('paused_reason', 200)->nullable();
            $table->integer('balance_cents')->nullable();            // as last read from the provider
            $table->char('balance_currency', 3)->nullable();
            $table->timestampTz('checked_at')->nullable();
            $table->timestampTz('baa_confirmed_at')->nullable();     // the clinic confirmed its BAA with the provider
            $table->foreignId('baa_confirmed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->auditColumns();

            $table->unique('organization_id');
        });

        // created_at is when the call or chat started.
        Schema::create('agent_conversations', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->ulid('ulid')->unique();
            $table->tenantForeignId('patient_id', 'patients')->nullable();          // NULL until identified
            $table->tenantForeignId('location_id', 'locations')->nullable();
            $table->tenantForeignId('clinic_phone_number_id', 'clinic_phone_numbers')->nullable();   // the number dialled or texted
            $table->string('channel', 10);                           // voice | sms | web
            $table->string('direction', 10);                         // inbound | outbound
            $table->char('caller_phone_hash', 64)->nullable();
            $table->text('reply_to')->nullable();                    // encrypted E.164: a text conversation, the number Pulse answers
            $table->text('caller_name')->nullable();                 // encrypted: the name the caller gave (not verified)
            $table->char('caller_attestation', 1)->nullable();       // STIR/SHAKEN from the phone company: A (number confirmed) | B | C; NULL = none
            $table->string('external_call_id', 100)->nullable();     // telephony vendor id
            $table->string('status', 15);                            // active | ended
            $table->string('outcome', 15)->nullable();               // booked | rescheduled | cancelled | answered | handed_off | abandoned
            $table->text('summary')->nullable();                     // encrypted
            $table->string('llm_model', 100);
            $table->foreignId('ai_prompt_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->text('recording_path')->nullable();              // only with call_recording consent
            $table->integer('cost_cents')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->auditColumns();

            $table->index(['organization_id', 'created_at']);
            $table->index(['organization_id', 'caller_phone_hash']);
        });

        Schema::create('agent_messages', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('agent_conversation_id', 'agent_conversations');
            $table->string('speaker', 10);                           // patient | agent | staff | system (Pulse's tool results)
            $table->text('content');                                 // encrypted: what was said ('' for a turn that only used tools)
            $table->text('blocks')->nullable();                      // encrypted JSON: Pulse in Vistora (texts): the model's turn as sent, replayed unchanged (TextWithPulse)
            $table->auditColumns();
        });

        Schema::create('agent_tool_calls', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('agent_conversation_id', 'agent_conversations');
            $table->tenantForeignId('api_client_id', 'api_clients')->nullable();   // NULL: Pulse inside Vistora (texts), no API token
            $table->string('tool_name', 50);                         // AgentTool: clinic_info | find_patient | verify_identity | list_visits | find_slots | hold_slot | confirm_hold | book | cancel | reschedule | handoff
            $table->text('arguments');                               // encrypted JSON
            $table->text('result')->nullable();                      // encrypted JSON
            $table->string('status', 10)->nullable();                // ok | error | denied (NULL while the call runs)
            $table->tenantForeignId('appointment_id', 'appointments')->nullable();
            $table->integer('duration_ms')->nullable();
            $table->auditColumns();
        });

        // Red-flag symptoms and never-automate topics, approved by a clinician.
        Schema::create('agent_escalation_rules', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->ulid('ulid')->unique();
            $table->string('name', 100);                             // Suicide or self-harm
            $table->string('rule_type', 20);                         // red_flag | never_automate | needs_approval
            $table->jsonb('match_definition');                       // {"description": …, "examples": [what callers say]}
            $table->tenantForeignId('appointment_type_id', 'appointment_types')->nullable();
            $table->string('action', 20);                            // stop_and_911 | warm_transfer | callback | request_approval
            $table->text('script_text')->nullable();
            $table->integer('version')->default(1);
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->auditColumns();
        });

        // Every handoff lands on a task in the work queue; a caller who calls again before it is done
        // adds their handoff to the same task (merged on the patient or the callback number).
        Schema::create('agent_handoffs', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('agent_conversation_id', 'agent_conversations');
            $table->tenantForeignId('task_id', 'tasks');
            $table->tenantForeignId('agent_escalation_rule_id', 'agent_escalation_rules')->nullable();
            $table->string('handoff_mode', 20);                      // warm_transfer | on_call_transfer | callback | next_business_day
            $table->string('reason_code', 20);                       // red_flag | never_automate | patient_request | identity_failed | needs_approval | tool_error
            $table->string('insurance_status', 20)->nullable();
            $table->string('sentiment', 10)->nullable();
            $table->foreignId('accepted_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('accepted_at')->nullable();
            $table->auditColumns();   // task_id is indexed by tenantForeignId; a caller who calls again adds a handoff to the same task
        });

        Schema::create('identity_verifications', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('patient_id', 'patients')->nullable();
            $table->tenantForeignId('agent_conversation_id', 'agent_conversations')->nullable();
            $table->tenantForeignId('task_id', 'tasks')->nullable();                 // a check the front desk made on a callback
            $table->unsignedBigInteger('patient_access_token_id')->nullable();       // FK added by the links migration
            $table->string('method', 15);                            // name_and_dob | sms_code | staff
            $table->boolean('is_successful');
            $table->jsonb('risk_signals')->nullable();               // RiskSignal values seen when it passed
            $table->auditColumns();

            $table->index(['organization_id', 'patient_access_token_id']);
        });

        // One-time codes, to prove someone holds a phone: the phone on a chart (a call, a callback), or
        // the number a patient gives on the online booking page (before any chart is made). Only a hash
        // is kept; a code is good for a few minutes and a few tries.
        Schema::create('verification_codes', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('patient_id', 'patients')->nullable();   // the chart whose phone it went to (a call or a callback)
            $table->tenantForeignId('agent_conversation_id', 'agent_conversations', 'cascade')->nullable();
            $table->tenantForeignId('task_id', 'tasks', 'cascade')->nullable();
            $table->char('phone_hash', 64)->nullable();              // online booking: the number it went to (blind index), no chart yet
            $table->char('code_hash', 64);
            $table->timestampTz('expires_at');
            $table->smallInteger('attempts')->default(0);
            $table->timestampTz('verified_at')->nullable();
            $table->auditColumns();

            $table->index(['organization_id', 'phone_hash', 'created_at']);   // codes per number per hour (SendBookingCode)
        });
        // the booking page's codes per clinic per hour and day (SendBookingCode)
        DB::statement('CREATE INDEX verification_codes_online_by_time ON verification_codes (organization_id, created_at) WHERE phone_hash IS NOT NULL');

        Schema::create('agent_conversation_reviews', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('agent_conversation_id', 'agent_conversations', 'cascade');
            $table->smallInteger('score');                           // 1..5
            $table->string('issue_type', 30)->nullable();
            $table->text('notes')->nullable();
            $table->auditColumns();
        });

        foreach (['appointments', 'follow_up_outreach_attempts'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->foreign(['organization_id', 'agent_conversation_id'])
                    ->references(['organization_id', 'id'])->on('agent_conversations')->restrictOnDelete();
                $table->index(['organization_id', 'agent_conversation_id']);
            });
        }

        Constraint::in('agent_conversations', 'channel', ['voice', 'sms', 'email', 'web']);
        Constraint::in('agent_conversations', 'direction', ['inbound', 'outbound']);
        Constraint::in('agent_conversations', 'status', ['active', 'ended']);
        Constraint::in('agent_conversations', 'outcome', ['booked', 'rescheduled', 'cancelled', 'answered', 'handed_off', 'abandoned']);
        Constraint::sameOrganization('agent_conversations', 'ai_prompt_id', 'ai_prompts');
        Constraint::check('agent_conversations', 'ended_has_time', "status <> 'ended' OR ended_at IS NOT NULL");
        Constraint::in('clinic_messaging_accounts', 'provider', ['twilio']);
        Constraint::in('clinic_messaging_accounts', 'status', ['off', 'on', 'paused']);
        Constraint::check('clinic_messaging_accounts', 'valid_account_sid', "account_sid ~ '^AC[0-9a-f]{32}$'");
        Constraint::check('clinic_messaging_accounts', 'on_has_number_and_baa', "status = 'off' OR (phone_number_id IS NOT NULL AND baa_confirmed_at IS NOT NULL)");
        Constraint::check('clinic_messaging_accounts', 'paused_has_reason', "(status = 'paused') = (paused_reason IS NOT NULL)");
        Constraint::check('clinic_phone_numbers', 'valid_number', "number ~ '^\\+[1-9][0-9]{7,14}$'");
        Constraint::in('agent_messages', 'speaker', ['patient', 'agent', 'staff', 'system']);
        Constraint::in('agent_tool_calls', 'tool_name', ['clinic_info', 'find_patient', 'verify_identity', 'send_code', 'check_code', 'list_visits', 'find_slots', 'hold_slot', 'confirm_hold', 'book', 'cancel', 'reschedule', 'handoff']);
        Constraint::in('agent_tool_calls', 'status', ['ok', 'error', 'denied']);
        Constraint::in('agent_escalation_rules', 'rule_type', ['red_flag', 'never_automate', 'needs_approval']);
        Constraint::in('agent_escalation_rules', 'action', ['stop_and_911', 'warm_transfer', 'callback', 'request_approval']);
        Constraint::in('agent_handoffs', 'handoff_mode', ['warm_transfer', 'on_call_transfer', 'callback', 'next_business_day']);
        Constraint::in('agent_handoffs', 'reason_code', ['red_flag', 'never_automate', 'patient_request', 'identity_failed', 'needs_approval', 'tool_error']);
        Constraint::in('identity_verifications', 'method', ['name_and_dob', 'sms_code', 'staff']);
        Constraint::in('agent_conversations', 'caller_attestation', ['A', 'B', 'C']);
        Constraint::check('verification_codes', 'one_subject', 'num_nonnulls(agent_conversation_id, task_id, phone_hash) = 1');   // a call, a callback, or a number online
        Constraint::check('verification_codes', 'chart_code_names_chart', 'phone_hash IS NOT NULL OR patient_id IS NOT NULL');
        Constraint::check('agent_conversation_reviews', 'valid_score', 'score BETWEEN 1 AND 5');

        $this->takeLocationFromTheNumber();
    }

    /**
     * A number that belongs to one location decides the conversation's location: the database fills it
     * in and refuses a different one. A whole-clinic number (no location) and web chats leave it to the
     * caller's choice. A composite foreign key can't say this, because the number's location may be NULL.
     */
    private function takeLocationFromTheNumber(): void
    {
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION agent_conversations_number_location() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE
                number_location_id bigint;
            BEGIN
                SELECT location_id INTO number_location_id FROM clinic_phone_numbers WHERE id = NEW.clinic_phone_number_id;

                IF number_location_id IS NULL THEN
                    RETURN NEW;
                ELSIF NEW.location_id IS NULL THEN
                    NEW.location_id := number_location_id;
                ELSIF NEW.location_id <> number_location_id THEN
                    RAISE EXCEPTION 'the conversation came in on a number of location %, not %', number_location_id, NEW.location_id
                        USING ERRCODE = 'check_violation';
                END IF;

                RETURN NEW;
            END $$
        SQL);

        DB::statement('CREATE TRIGGER agent_conversations_number_location BEFORE INSERT OR UPDATE OF clinic_phone_number_id, location_id ON agent_conversations FOR EACH ROW EXECUTE FUNCTION agent_conversations_number_location()');
    }

    public function down(): void
    {
        foreach (['appointments', 'follow_up_outreach_attempts'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropForeign(['organization_id', 'agent_conversation_id']);
                $table->dropIndex(['organization_id', 'agent_conversation_id']);
            });
        }

        DB::statement('DROP FUNCTION IF EXISTS agent_conversations_number_location() CASCADE');
        Schema::dropIfExists('agent_conversation_reviews');
        Schema::dropIfExists('verification_codes');
        Schema::dropIfExists('identity_verifications');
        Schema::dropIfExists('agent_handoffs');
        Schema::dropIfExists('agent_escalation_rules');
        Schema::dropIfExists('agent_tool_calls');
        Schema::dropIfExists('agent_messages');
        Schema::dropIfExists('agent_conversations');
        Schema::dropIfExists('clinic_messaging_accounts');
        Schema::dropIfExists('clinic_phone_numbers');
    }
};
