<?php

use App\Support\Database\Constraint;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Client messaging, after the trial server went live (the migrations before this are as it ran them):
 * emails and their consent, message privacy and the name messages start with, the session a message
 * is about, reminder kinds (ahead / join), message wordings, and each clinic's own Twilio account.
 * Nothing is dropped but appointment_reminders.channel, which nothing reads any more (a reminder goes
 * the way its person is reached).
 *
 * The one definition of all of it, for a new database and a live one alike. Each step runs only where
 * it's missing: a database that ran an earlier build of these changes is brought to the same schema.
 */
return new class extends Migration
{
    private const KINDS = ['booked', 'first_booked', 'requested', 'moved', 'reminder', 'join', 'declined', 'move_declined', 'called_off', 'cancelled', 'series_cancelled'];

    public function up(): void
    {
        $this->clientPrivacy();
        $this->emails();
        $this->messagesAboutSessions();
        $this->reminderKinds();
        $this->wordings();
        $this->clinicTwilio();
    }

    /** Back to the schema before client messaging (a reminder's channel comes back empty: its old value is gone). */
    public function down(): void
    {
        Schema::dropIfExists('clinic_messaging_accounts');
        Schema::dropIfExists('message_wordings');
        Schema::dropIfExists('platform_message_wordings');
        Schema::table('clinic_phone_numbers', fn (Blueprint $table) => $table->dropColumn('provider_sid'));

        DB::statement('DROP INDEX IF EXISTS appointment_reminders_one_waiting');
        DB::statement('ALTER TABLE appointment_reminders DROP CONSTRAINT IF EXISTS appointment_reminders_kind_enum');
        Schema::table('appointment_reminders', function (Blueprint $table) {
            $table->dropColumn('kind');
            $table->string('channel', 10)->nullable();
        });
        Constraint::uniqueWhere('appointment_reminders', 'one_waiting', 'organization_id, appointment_id, channel', "status = 'scheduled'");

        Schema::table('patient_messages', fn (Blueprint $table) => $table->dropColumn('appointment_id'));   // its key and index go with it
        DB::statement('ALTER TABLE patient_consents DROP CONSTRAINT IF EXISTS patient_consents_consent_type_enum');
        // NOT VALID: the email consents already given stay on record; new ones are refused
        DB::statement("ALTER TABLE patient_consents ADD CONSTRAINT patient_consents_consent_type_enum CHECK (consent_type IN ('sms', 'voice_calls', 'call_recording', 'ai_communication', 'privacy_notice')) NOT VALID");
        Schema::table('patient_emails', fn (Blueprint $table) => $table->dropColumn('can_receive_email'));
        DB::statement('ALTER TABLE patients DROP CONSTRAINT IF EXISTS patients_message_privacy_enum');
        Schema::table('patients', fn (Blueprint $table) => $table->dropColumn('message_privacy'));
        DB::statement('ALTER TABLE clinic_settings DROP CONSTRAINT IF EXISTS clinic_settings_message_privacy_enum');
        Schema::table('clinic_settings', fn (Blueprint $table) => $table->dropColumn(['message_privacy', 'message_name']));
    }

    private function clientPrivacy(): void
    {
        if (! Schema::hasColumn('clinic_settings', 'message_privacy')) {
            Schema::table('clinic_settings', function (Blueprint $table) {
                $table->string('message_privacy', 10)->default('discreet');
                $table->string('message_name', 30)->nullable();
            });
            Constraint::in('clinic_settings', 'message_privacy', ['discreet', 'standard', 'detailed']);
        }

        if (! Schema::hasColumn('patients', 'message_privacy')) {
            Schema::table('patients', fn (Blueprint $table) => $table->string('message_privacy', 10)->nullable());
            Constraint::in('patients', 'message_privacy', ['discreet', 'standard', 'detailed']);
        }
    }

    private function emails(): void
    {
        if (! Schema::hasColumn('patient_emails', 'can_receive_email')) {
            Schema::table('patient_emails', fn (Blueprint $table) => $table->boolean('can_receive_email')->default(false));
        }

        DB::statement('ALTER TABLE patient_consents DROP CONSTRAINT IF EXISTS patient_consents_consent_type_enum');
        Constraint::in('patient_consents', 'consent_type', ['sms', 'email', 'voice_calls', 'call_recording', 'ai_communication', 'privacy_notice']);
    }

    private function messagesAboutSessions(): void
    {
        if (! Schema::hasColumn('patient_messages', 'appointment_id')) {
            Schema::table('patient_messages', fn (Blueprint $table) => $table->tenantForeignId('appointment_id', 'appointments')->nullable());
        }
    }

    private function reminderKinds(): void
    {
        if (Schema::hasColumn('appointment_reminders', 'kind')) {
            return;
        }

        DB::statement('DROP INDEX IF EXISTS appointment_reminders_one_waiting');
        DB::statement('ALTER TABLE appointment_reminders DROP CONSTRAINT IF EXISTS appointment_reminders_channel_enum');
        Schema::table('appointment_reminders', function (Blueprint $table) {
            $table->dropColumn('channel');
            $table->string('kind', 10)->default('ahead');
        });
        Constraint::uniqueWhere('appointment_reminders', 'one_waiting', 'organization_id, appointment_id, kind', "status = 'scheduled'");
        Constraint::in('appointment_reminders', 'kind', ['ahead', 'join']);
    }

    private function wordings(): void
    {
        if (! Schema::hasTable('platform_message_wordings')) {
            Schema::create('platform_message_wordings', function (Blueprint $table) {
                $table->id();
                $table->string('kind', 30);
                $table->smallInteger('version');
                $table->string('subject', 80);
                $table->string('body', 320);
                $table->auditColumns();

                $table->unique(['kind', 'version']);
            });
            Constraint::in('platform_message_wordings', 'kind', self::KINDS);
            Constraint::check('platform_message_wordings', 'valid_version', 'version > 0');
            RowLevelSecurity::clockUpdatedAt('platform_message_wordings');
            DB::statement('REVOKE INSERT, UPDATE, DELETE, TRUNCATE ON platform_message_wordings FROM '.RowLevelSecurity::RUNTIME_ROLE);   // the platform's: clinics read it
        }

        if (! Schema::hasTable('message_wordings')) {
            Schema::create('message_wordings', function (Blueprint $table) {
                $table->id();
                $table->tenant();
                $table->string('kind', 30);
                $table->string('subject', 80);
                $table->string('body', 320);
                $table->smallInteger('based_on_version')->default(0);
                $table->auditColumns();

                $table->unique(['organization_id', 'kind']);
            });
            Constraint::in('message_wordings', 'kind', self::KINDS);
            Constraint::check('message_wordings', 'valid_based_on_version', 'based_on_version >= 0');
            RowLevelSecurity::enable('message_wordings');
            RowLevelSecurity::clockUpdatedAt('message_wordings');
        }
    }

    private function clinicTwilio(): void
    {
        if (! Schema::hasColumn('clinic_phone_numbers', 'provider_sid')) {
            Schema::table('clinic_phone_numbers', fn (Blueprint $table) => $table->string('provider_sid', 34)->nullable());
        }

        if (Schema::hasTable('clinic_messaging_accounts')) {
            return;
        }

        Schema::create('clinic_messaging_accounts', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('provider', 20)->default('twilio');
            $table->string('account_sid', 34);
            $table->text('auth_token');                              // encrypted
            $table->string('account_name', 100)->nullable();
            $table->tenantForeignId('phone_number_id', 'clinic_phone_numbers')->nullable();
            $table->string('status', 10)->default('off');
            $table->string('paused_reason', 200)->nullable();
            $table->integer('balance_cents')->nullable();
            $table->char('balance_currency', 3)->nullable();
            $table->timestampTz('checked_at')->nullable();
            $table->timestampTz('baa_confirmed_at')->nullable();
            $table->foreignId('baa_confirmed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->auditColumns();

            $table->unique('organization_id');
        });
        Constraint::in('clinic_messaging_accounts', 'provider', ['twilio']);
        Constraint::in('clinic_messaging_accounts', 'status', ['off', 'on', 'paused']);
        Constraint::check('clinic_messaging_accounts', 'valid_account_sid', "account_sid ~ '^AC[0-9a-f]{32}$'");
        Constraint::check('clinic_messaging_accounts', 'on_has_number_and_baa', "status = 'off' OR (phone_number_id IS NOT NULL AND baa_confirmed_at IS NOT NULL)");
        Constraint::check('clinic_messaging_accounts', 'paused_has_reason', "(status = 'paused') = (paused_reason IS NOT NULL)");
        RowLevelSecurity::enable('clinic_messaging_accounts');
        RowLevelSecurity::clockUpdatedAt('clinic_messaging_accounts');
    }
};
