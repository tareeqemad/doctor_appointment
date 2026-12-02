<?php

use App\Support\Database\Constraint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Patient links and messages. No patient account in P1: a signed link opens one
 * appointment or one form and never shows clinical data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->char('token_hash', 64)->unique();
            $table->string('purpose', 25);                           // appointment_action | slot_offer | intake | check_in | follow_up_booking
            $table->tenantForeignId('patient_id', 'patients');
            $table->tenantForeignId('appointment_id', 'appointments')->nullable();
            $table->tenantForeignId('follow_up_request_id', 'follow_up_requests')->nullable();
            $table->unsignedBigInteger('patient_account_id')->nullable();           // P3: FK to patient_accounts
            $table->jsonb('scopes');
            $table->boolean('is_step_up_required')->default(false);
            $table->timestampTz('stepped_up_at')->nullable();
            $table->smallInteger('failed_step_ups')->default(0);      // wrong answers to the step-up check (a link that guesses too often is revoked)
            $table->smallInteger('max_uses')->nullable();
            $table->smallInteger('use_count')->default(0);
            $table->string('created_by_type', 15);                   // staff | agent | system
            $table->timestampTz('expires_at');
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampTz('last_used_at')->nullable();
            $table->auditColumns();
        });

        // Times texted to a patient instead of a callback (/t/{token}): one row per time; the one they
        // pick gets the visit it became. Re-checked when picked, so a taken time is never double-booked.
        Schema::create('slot_offers', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->tenant();
            $table->tenantForeignId('patient_access_token_id', 'patient_access_tokens', 'cascade');
            $table->tenantForeignId('task_id', 'tasks')->nullable();
            $table->tenantForeignId('appointment_type_id', 'appointment_types');
            $table->tenantForeignId('provider_id', 'providers');
            $table->tenantForeignId('location_id', 'locations');
            $table->string('visit_mode', 15);                        // in_person | telehealth
            $table->timestampTz('starts_at');
            $table->tenantForeignId('appointment_id', 'appointments')->nullable()->unique();
            $table->auditColumns();
        });

        // A form sent to one person (alone, or one of a couple's or family's people), what they answered and
        // signed. Completed, it is sealed: content_hash covers the questions, answers and signature, so the
        // clinic can show it was never changed (ESIGN: who signed, when, from where, and to what).
        Schema::create('patient_forms', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->ulid('ulid')->unique();
            $table->tenantForeignId('patient_id', 'patients', index: false);   // covered by (organization_id, patient_id, status)
            $table->tenantForeignId('appointment_id', 'appointments')->nullable();   // the session it was sent before, if any
            $table->unsignedBigInteger('form_template_id');
            $table->unsignedBigInteger('form_template_version_id');
            $table->string('status', 15);                            // PatientFormStatus: sent | started | completed | withdrawn
            $table->text('answers')->nullable();                     // encrypted JSON: field key → answer
            $table->text('signed_name')->nullable();                 // encrypted: the name they typed to sign
            $table->text('signature')->nullable();                   // encrypted: the signature they drew (an SVG path)
            $table->timestampTz('completed_at')->nullable();
            $table->string('completed_from_ip', 45)->nullable();
            $table->string('completed_user_agent', 255)->nullable();
            $table->char('content_hash', 64)->nullable();            // sha256 of what was asked, answered and signed, and when
            $table->auditColumns();

            $table->foreign(['organization_id', 'form_template_version_id', 'form_template_id'], 'patient_forms_version_agrees')
                ->references(['organization_id', 'id', 'form_template_id'])->on('form_template_versions')->restrictOnDelete();
            $table->index(['organization_id', 'patient_id', 'status']);
        });

        // Every SMS/email in or out. SMS bodies carry no health information, only a link.
        Schema::create('patient_messages', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->ulid('ulid')->unique();                          // how Pulse names a text it reads (TriageText)
            $table->tenantForeignId('patient_id', 'patients', index: false)->nullable();   // covered by (organization_id, patient_id, created_at)
            $table->tenantForeignId('task_id', 'tasks')->nullable();   // an inbound text: the inbox task it went to (ReceiveText)
            $table->tenantForeignId('agent_conversation_id', 'agent_conversations')->nullable();   // an inbound text Pulse answers: its conversation (TextWithPulse)
            $table->tenantForeignId('appointment_id', 'appointments')->nullable();   // the session it is about: an email sent later carries the session's calendar as it is then
            $table->string('direction', 10);                         // inbound | outbound
            $table->string('channel', 10);                           // sms | email | voice
            $table->string('author_type', 15);                       // patient | staff | agent | system
            $table->text('body');                                    // encrypted
            $table->string('status', 15);                            // queued | sent | delivered | failed | received
            $table->timestampTz('send_after')->nullable();           // queued until then: a text the clinic sends on its own waits out the night (texts_from / texts_until)
            $table->boolean('must_reach')->default(false);           // a decline, a cancellation: if it can't be sent, a person calls instead (TextPatient)
            $table->string('external_message_id', 100)->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampTz('triaged_at')->nullable();           // an inbound text: Pulse read it (in its conversation, or for a crisis); a STOP / START / HELP needs no reading: set at once
            $table->auditColumns();

            $table->index(['organization_id', 'patient_id', 'created_at']);
            $table->unique(['organization_id', 'id', 'channel']);    // lets outreach check it names the message's channel
            $table->index(['external_message_id', 'organization_id']);   // the provider's delivery reports and retried webhooks find their message
        });
        // The queued-texts sender (messages:send-queued) looks only at texts still waiting.
        DB::statement("CREATE INDEX patient_messages_waiting ON patient_messages (organization_id, send_after) WHERE status = 'queued'");
        // Texts Pulse hasn't read yet, oldest first.
        DB::statement("CREATE INDEX patient_messages_to_triage ON patient_messages (organization_id, created_at) WHERE direction = 'inbound' AND triaged_at IS NULL");

        // When a session's reminder goes out. Who gets it is decided then: everyone still expected at it (a
        // person who joins a couple's sessions later is reminded too), each with their own text and link.
        Schema::create('appointment_reminders', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('appointment_id', 'appointments', 'cascade');   // when to remind: each person by the way that reaches them (their message's channel)
            $table->string('kind', 10)->default('ahead');            // ReminderKind: ahead (the day before, in the clinic's hours) | join (a video session, minutes before)
            $table->timestampTz('scheduled_at');
            $table->string('status', 15);                            // scheduled | sent | skipped (the session was off by then)
            $table->auditColumns();
        });

        // Each person a reminder went to, and the message they got (none: no number that takes texts).
        // Whether it reached them is the message's own status.
        Schema::create('appointment_reminder_recipients', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('appointment_reminder_id', 'appointment_reminders', 'cascade', index: false);   // the unique index below covers it
            $table->tenantForeignId('patient_id', 'patients');
            $table->tenantForeignId('patient_message_id', 'patient_messages')->nullable();
            $table->auditColumns();

            $table->unique(['organization_id', 'appointment_reminder_id', 'patient_id'], 'appointment_reminder_recipients_once');
        });

        // The reminder job only looks at reminders still to send.
        DB::statement("CREATE INDEX appointment_reminders_due ON appointment_reminders (scheduled_at) WHERE status = 'scheduled'");
        Constraint::uniqueWhere('appointment_reminders', 'one_waiting', 'organization_id, appointment_id, kind', "status = 'scheduled'");   // each reminder of a session, once
        Constraint::in('appointment_reminders', 'kind', ['ahead', 'join']);

        Schema::table('patient_consents', function (Blueprint $table) {
            $table->foreign(['organization_id', 'evidence_patient_message_id'])
                ->references(['organization_id', 'id'])->on('patient_messages')->restrictOnDelete();
        });

        // An outreach attempt that went out as a message has the message's channel.
        Schema::table('follow_up_outreach_attempts', function (Blueprint $table) {
            $table->foreign(['organization_id', 'patient_message_id', 'channel'], 'follow_up_outreach_attempts_patient_message_id_agrees')
                ->references(['organization_id', 'id', 'channel'])->on('patient_messages')->restrictOnDelete();
        });

        Schema::table('identity_verifications', function (Blueprint $table) {
            $table->foreign(['organization_id', 'patient_access_token_id'])
                ->references(['organization_id', 'id'])->on('patient_access_tokens')->restrictOnDelete();
        });

        // A link or a form about a session is for one of its people (its contact, or a partner or family member).
        foreach (['patient_access_tokens', 'patient_forms'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) use ($table) {
                $blueprint->foreign(['organization_id', 'appointment_id', 'patient_id'], $table.'_appointment_id_agrees')
                    ->references(['organization_id', 'appointment_id', 'patient_id'])->on('appointment_attendees')
                    ->deferrable()->initiallyImmediate();   // a merge (MergePatients) moves both and drops a person counted twice, checked at commit (no action, not restrict)
            });
        }

        Constraint::in('patient_access_tokens', 'purpose', ['appointment_action', 'slot_offer', 'intake', 'check_in', 'follow_up_booking']);
        Constraint::in('slot_offers', 'visit_mode', ['in_person', 'telehealth']);
        Constraint::in('patient_access_tokens', 'created_by_type', ['staff', 'agent', 'patient_link', 'system']);
        Constraint::check('patient_access_tokens', 'valid_failed_step_ups', 'failed_step_ups >= 0');
        Constraint::check('patient_access_tokens', 'uses_within_limit', 'max_uses IS NULL OR use_count <= max_uses');
        Constraint::in('patient_forms', 'status', ['sent', 'started', 'completed', 'withdrawn']);
        // a form waits once per person: sent again, it's the same one
        Constraint::uniqueWhere('patient_forms', 'one_open_per_form', 'organization_id, patient_id, form_template_id', "status IN ('sent', 'started')");
        Constraint::check('patient_forms', 'sealed_when_completed', "(status = 'completed') = (completed_at IS NOT NULL AND content_hash IS NOT NULL AND answers IS NOT NULL)");
        Constraint::check('patient_forms', 'signed_with_both', '(signed_name IS NULL) = (signature IS NULL)');
        Constraint::check('patient_forms', 'signed_when_completed', "signed_name IS NULL OR status = 'completed'");
        Constraint::in('patient_messages', 'direction', ['inbound', 'outbound']);
        Constraint::in('patient_messages', 'channel', ['voice', 'sms', 'email', 'web']);
        Constraint::in('patient_messages', 'author_type', ['patient', 'staff', 'agent', 'system']);
        Constraint::in('patient_messages', 'status', ['queued', 'sent', 'delivered', 'failed', 'received']);
        Constraint::in('appointment_reminders', 'status', ['scheduled', 'sent', 'skipped']);
    }

    public function down(): void
    {
        Schema::table('identity_verifications', function (Blueprint $table) {
            $table->dropForeign(['organization_id', 'patient_access_token_id']);
        });
        Schema::table('follow_up_outreach_attempts', function (Blueprint $table) {
            $table->dropForeign('follow_up_outreach_attempts_patient_message_id_agrees');
        });
        Schema::table('patient_consents', function (Blueprint $table) {
            $table->dropForeign(['organization_id', 'evidence_patient_message_id']);
        });

        Schema::dropIfExists('appointment_reminder_recipients');
        Schema::dropIfExists('appointment_reminders');
        Schema::dropIfExists('slot_offers');
        Schema::dropIfExists('patient_messages');
        Schema::dropIfExists('patient_forms');
        Schema::dropIfExists('patient_access_tokens');
    }
};
