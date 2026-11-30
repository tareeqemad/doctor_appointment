<?php

use App\Enums\Actor;
use App\Enums\Channel;
use App\Enums\Direction;
use App\Enums\FormRequestStatus;
use App\Enums\MessageAuthor;
use App\Enums\MessageStatus;
use App\Enums\ReminderStatus;
use App\Enums\TokenPurpose;
use App\Support\Database\Constraint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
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
            $table->string('purpose', 25);                           // appointment_action | intake | check_in | follow_up_booking
            $table->tenantForeignId('patient_id', 'patients');
            $table->tenantForeignId('appointment_id', 'appointments')->nullable();
            $table->tenantForeignId('follow_up_request_id', 'follow_up_requests')->nullable();
            $table->unsignedBigInteger('patient_account_id')->nullable();           // P3: FK to patient_accounts
            $table->jsonb('scopes');
            $table->boolean('is_step_up_required')->default(false);
            $table->timestampTz('stepped_up_at')->nullable();
            $table->smallInteger('max_uses')->nullable();
            $table->smallInteger('use_count')->default(0);
            $table->string('created_via', 10);                       // staff | agent | system
            $table->timestampTz('expires_at');
            $table->timestampTz('last_used_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('form_requests', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('patient_id', 'patients');
            $table->tenantForeignId('appointment_id', 'appointments')->nullable();
            $table->tenantForeignId('form_template_id', 'form_templates');
            $table->tenantForeignId('patient_access_token_id', 'patient_access_tokens')->nullable();
            $table->string('status', 15);                            // sent | started | completed | expired
            $table->text('answers')->nullable();                     // encrypted JSON
            $table->timestampTz('sent_at');
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();
        });

        // Every SMS/email in or out. SMS bodies carry no health information, only a link.
        Schema::create('patient_messages', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('patient_id', 'patients')->nullable();
            $table->string('direction', 10);                         // inbound | outbound
            $table->string('channel', 10);                           // sms | email | voice
            $table->string('author_type', 15);                       // patient | staff | agent | system
            $table->foreignId('author_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('body');                                    // encrypted
            $table->string('status', 15);                            // queued | sent | delivered | failed | received
            $table->string('external_message_id', 100)->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampsTz();

            $table->index(['organization_id', 'patient_id', 'created_at']);
        });

        Schema::create('appointment_reminders', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('appointment_id', 'appointments', 'cascade');
            $table->string('channel', 10);                           // sms | voice | email
            $table->timestampTz('scheduled_at');
            $table->timestampTz('sent_at')->nullable();
            $table->string('status', 15);                            // scheduled | sent | failed | skipped
            $table->tenantForeignId('patient_message_id', 'patient_messages')->nullable();
            $table->timestampsTz();

            $table->index(['status', 'scheduled_at']);
        });

        Schema::table('patient_consents', function (Blueprint $table) {
            $table->foreign(['organization_id', 'evidence_patient_message_id'])
                ->references(['organization_id', 'id'])->on('patient_messages')->restrictOnDelete();
        });

        Schema::table('follow_up_outreach_attempts', function (Blueprint $table) {
            $table->foreign(['organization_id', 'patient_message_id'])
                ->references(['organization_id', 'id'])->on('patient_messages')->restrictOnDelete();
        });

        Schema::table('identity_verifications', function (Blueprint $table) {
            $table->foreign(['organization_id', 'patient_access_token_id'])
                ->references(['organization_id', 'id'])->on('patient_access_tokens')->restrictOnDelete();
        });

        Constraint::enum('patient_access_tokens', 'purpose', TokenPurpose::class);
        Constraint::enum('patient_access_tokens', 'created_via', Actor::class);
        Constraint::check('patient_access_tokens', 'uses_within_limit', 'max_uses IS NULL OR use_count <= max_uses');
        Constraint::enum('form_requests', 'status', FormRequestStatus::class);
        Constraint::enum('patient_messages', 'direction', Direction::class);
        Constraint::enum('patient_messages', 'channel', Channel::class);
        Constraint::enum('patient_messages', 'author_type', MessageAuthor::class);
        Constraint::enum('patient_messages', 'status', MessageStatus::class);
        Constraint::enum('appointment_reminders', 'channel', Channel::class);
        Constraint::enum('appointment_reminders', 'status', ReminderStatus::class);
    }

    public function down(): void
    {
        Schema::table('identity_verifications', function (Blueprint $table) {
            $table->dropForeign(['organization_id', 'patient_access_token_id']);
        });
        Schema::table('follow_up_outreach_attempts', function (Blueprint $table) {
            $table->dropForeign(['organization_id', 'patient_message_id']);
        });
        Schema::table('patient_consents', function (Blueprint $table) {
            $table->dropForeign(['organization_id', 'evidence_patient_message_id']);
        });

        Schema::dropIfExists('appointment_reminders');
        Schema::dropIfExists('patient_messages');
        Schema::dropIfExists('form_requests');
        Schema::dropIfExists('patient_access_tokens');
    }
};
