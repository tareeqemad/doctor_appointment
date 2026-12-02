<?php

use App\Support\Database\Constraint;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Clients' emails go from the clinic's own mailbox (Settings → Email): its address, sent through its
 * own provider, in its Sent folder, with replies to it. Until one is on, they go from Vistora.
 *
 * clinic_email_accounts  the clinic's mailbox: how it signs in (a password at its mail server, or
 *                        Google / Microsoft), its secret (encrypted), on or paused with why
 * patient_messages       send_tries: a send the provider put off for now (busy, out of reach) is
 *                        tried again a few times before it fails
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clinic_email_accounts', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('sign_in', 10);                           // password | google | microsoft
            $table->string('provider', 20)->nullable();              // config/mailboxes.php; NULL: one we don't know
            $table->string('address', 254);                          // what clients see it from
            $table->string('sender_name', 100);
            $table->string('smtp_host', 255)->nullable();            // sign_in password: its mail server
            $table->integer('smtp_port')->nullable();
            $table->string('smtp_security', 3)->nullable();          // ssl (465) | tls (STARTTLS, 587)
            $table->string('username', 254)->nullable();
            $table->text('secret');                                  // encrypted: the password, or the refresh token
            $table->text('access_token')->nullable();                // encrypted: Google / Microsoft, for an hour
            $table->timestampTz('access_token_expires_at')->nullable();
            $table->string('status', 10)->default('off');
            $table->string('paused_reason', 200)->nullable();
            $table->timestampTz('checked_at')->nullable();
            $table->timestampTz('baa_confirmed_at')->nullable();     // NULL when on: a free account (no BAA), as the clinic was told
            $table->foreignId('baa_confirmed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->auditColumns();

            $table->unique('organization_id');
        });

        Constraint::in('clinic_email_accounts', 'sign_in', ['password', 'google', 'microsoft']);
        Constraint::in('clinic_email_accounts', 'status', ['off', 'on', 'paused']);
        Constraint::in('clinic_email_accounts', 'smtp_security', ['ssl', 'tls']);
        Constraint::check('clinic_email_accounts', 'password_has_server', "sign_in <> 'password' OR (smtp_host IS NOT NULL AND smtp_port BETWEEN 1 AND 65535 AND smtp_security IS NOT NULL AND username IS NOT NULL)");
        Constraint::check('clinic_email_accounts', 'paused_has_reason', "(status = 'paused') = (paused_reason IS NOT NULL)");
        RowLevelSecurity::enable('clinic_email_accounts');
        RowLevelSecurity::clockUpdatedAt('clinic_email_accounts');

        Schema::table('patient_messages', fn (Blueprint $table) => $table->smallInteger('send_tries')->default(0));
    }

    public function down(): void
    {
        Schema::table('patient_messages', fn (Blueprint $table) => $table->dropColumn('send_tries'));
        Schema::dropIfExists('clinic_email_accounts');
    }
};
