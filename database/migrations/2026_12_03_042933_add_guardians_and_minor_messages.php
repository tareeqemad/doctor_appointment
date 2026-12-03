<?php

use App\Support\Database\Constraint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Clients under 18 and their guardians.
 *
 * patient_contacts  a guardian (is_guardian) gets the clinic's texts and emails about the client, each
 *                   only once they agreed to it (when: *_agreed_at); their number and address are kept
 *                   with a blind index, so a reply from the guardian finds the client
 * patients          minor_messages: who a minor's messages go to (guardian | both | client); NULL: the
 *                   clinic's default for their age
 * clinic_settings   those defaults: a child's (under teen_from_age) and a teen's
 */
return new class extends Migration
{
    private const WHO = ['guardian', 'both', 'client'];

    public function up(): void
    {
        Schema::table('patient_contacts', function (Blueprint $table) {
            $table->text('email')->nullable();                       // encrypted
            $table->char('phone_hash', 64)->nullable();
            $table->char('email_hash', 64)->nullable();
            $table->timestampTz('texts_agreed_at')->nullable();      // NULL: no texts to them
            $table->timestampTz('emails_agreed_at')->nullable();     // NULL: no emails to them
            $table->index(['organization_id', 'phone_hash']);
        });
        Constraint::check('patient_contacts', 'texts_need_a_phone', 'texts_agreed_at IS NULL OR phone IS NOT NULL');
        Constraint::check('patient_contacts', 'emails_need_an_address', 'emails_agreed_at IS NULL OR email IS NOT NULL');

        Schema::table('patients', fn (Blueprint $table) => $table->string('minor_messages', 10)->nullable());
        Constraint::in('patients', 'minor_messages', self::WHO);

        Schema::table('clinic_settings', function (Blueprint $table) {
            $table->string('minor_messages_child', 10)->default('guardian');
            $table->string('minor_messages_teen', 10)->default('both');
            $table->smallInteger('teen_from_age')->default(12);
        });
        Constraint::in('clinic_settings', 'minor_messages_child', self::WHO);
        Constraint::in('clinic_settings', 'minor_messages_teen', self::WHO);
        Constraint::check('clinic_settings', 'teen_age_between', 'teen_from_age BETWEEN 10 AND 17');
    }

    public function down(): void
    {
        foreach (['minor_messages_child_enum', 'minor_messages_teen_enum', 'teen_age_between'] as $constraint) {
            DB::statement("ALTER TABLE clinic_settings DROP CONSTRAINT IF EXISTS clinic_settings_{$constraint}");
        }
        Schema::table('clinic_settings', fn (Blueprint $table) => $table->dropColumn(['minor_messages_child', 'minor_messages_teen', 'teen_from_age']));
        DB::statement('ALTER TABLE patients DROP CONSTRAINT IF EXISTS patients_minor_messages_enum');
        Schema::table('patients', fn (Blueprint $table) => $table->dropColumn('minor_messages'));
        DB::statement('ALTER TABLE patient_contacts DROP CONSTRAINT IF EXISTS patient_contacts_texts_need_a_phone');
        DB::statement('ALTER TABLE patient_contacts DROP CONSTRAINT IF EXISTS patient_contacts_emails_need_an_address');
        Schema::table('patient_contacts', function (Blueprint $table) {
            $table->dropIndex(['organization_id', 'phone_hash']);
            $table->dropColumn(['email', 'phone_hash', 'email_hash', 'texts_agreed_at', 'emails_agreed_at']);
        });
    }
};
