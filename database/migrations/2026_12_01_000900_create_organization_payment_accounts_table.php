<?php

use App\Support\Database\Constraint;
use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Clients pay the clinic through its own Stripe account (Settings → Payments): the money goes to the
 * clinic, never through the platform, and the cards clients already saved there are used as they are.
 *
 * organization_payment_accounts  the clinic's Stripe account: its key (encrypted), checked with Stripe,
 *                          and what the key may not do (checked daily: CheckPayments)
 * payment_customers        the clinic's Stripe customers and the card each has saved, linked to a client
 * patient_payments          each charge: how much, for which session, what Stripe answered
 *
 * Card details are never stored: only the brand, last four digits and expiry Stripe shows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_payment_accounts', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('provider', 20)->default('stripe');
            $table->text('secret_key')->comment('encrypted: a restricted key (rk_…) the clinic made for Vistora');
            $table->string('external_account_id', 40)->nullable()->comment('acct_…');
            $table->string('account_name', 100)->nullable();
            $table->boolean('is_live')->comment('a test key charges nothing real');
            $table->timestampTz('sync_started_at')->nullable()->comment('reading its customers from Stripe (a job)');
            $table->timestampTz('synced_at')->nullable();
            $table->jsonb('missing_permissions')->default('[]')->comment('what the key may not do, of what Vistora needs (StripePermission): ["charges", …]; [] all there');
            $table->timestampTz('checked_at')->nullable()->comment('when its permissions were last checked with Stripe');
            $table->auditColumns();

            $table->unique('organization_id');

            $table->comment('A clinic\'s payment account at the card provider.');
        });

        Constraint::in('organization_payment_accounts', 'provider', ['stripe']);
        Constraint::check('organization_payment_accounts', 'known_permissions', "jsonb_typeof(missing_permissions) = 'array' AND missing_permissions <@ '[\"customers\", \"payment_methods\", \"charges\", \"payment_intents\"]'::jsonb");

        RowLevelSecurity::enable('organization_payment_accounts');
        Stamps::on('organization_payment_accounts');
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_payment_accounts');
    }
};
