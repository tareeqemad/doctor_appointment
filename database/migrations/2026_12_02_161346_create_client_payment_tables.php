<?php

use App\Actions\Access\InstallSystemRoles;
use App\Support\Database\Constraint;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Clients pay the clinic through its own Stripe account (Settings → Payments): the money goes to the
 * clinic, never through the platform, and the cards clients already saved there are used as they are.
 *
 * clinic_payment_accounts  the clinic's Stripe account: its key (encrypted), checked with Stripe
 * payment_customers        the clinic's Stripe customers and the card each has saved, linked to a client
 * client_payments          each charge: how much, for which session, what Stripe answered
 *
 * Card details are never stored: only the brand, last four digits and expiry Stripe shows.
 */
return new class extends Migration
{
    private const TABLES = ['clinic_payment_accounts', 'payment_customers', 'client_payments'];

    public function up(): void
    {
        Schema::create('clinic_payment_accounts', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('provider', 20)->default('stripe');
            $table->text('secret_key');                              // encrypted: a restricted key (rk_…) the clinic made for Vistora
            $table->string('account_id', 40)->nullable();            // acct_…
            $table->string('account_name', 100)->nullable();
            $table->boolean('is_live');                              // a test key charges nothing real
            $table->timestampTz('checked_at')->nullable();
            $table->timestampTz('sync_started_at')->nullable();      // reading its customers from Stripe (a job)
            $table->timestampTz('synced_at')->nullable();
            $table->auditColumns();

            $table->unique('organization_id');
        });

        Schema::create('payment_customers', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('provider_customer_id', 255);             // cus_…
            $table->tenantForeignId('patient_id', 'patients')->nullable();   // the client it is; NULL: not matched yet
            $table->boolean('is_ignored')->default(false);           // the clinic said it's no client of theirs
            $table->text('name')->nullable();                        // encrypted, as Stripe has it: for matching by hand
            $table->text('email')->nullable();                       // encrypted
            $table->string('payment_method_id', 255)->nullable();    // pm_… / card_…: the saved card; NULL: none
            $table->string('card_brand', 20)->nullable();
            $table->char('card_last4', 4)->nullable();
            $table->smallInteger('card_exp_month')->nullable();
            $table->smallInteger('card_exp_year')->nullable();
            $table->timestampTz('synced_at');
            $table->auditColumns();

            $table->unique(['organization_id', 'provider_customer_id']);
        });

        Schema::create('client_payments', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->ulid('ulid')->unique();
            $table->tenantForeignId('patient_id', 'patients');
            $table->tenantForeignId('appointment_id', 'appointments')->nullable();   // the session it pays for
            $table->tenantForeignId('payment_customer_id', 'payment_customers');
            $table->integer('amount_cents');
            $table->char('currency', 3)->default('usd');
            $table->string('status', 20);                            // ClientPaymentStatus
            $table->string('provider_payment_id', 255)->nullable();  // pi_…
            $table->string('failure_reason', 300)->nullable();
            $table->string('card_brand', 20)->nullable();            // the card it was charged on, as it was
            $table->char('card_last4', 4)->nullable();
            $table->auditColumns();                                  // created_by: who charged it

            $table->index(['organization_id', 'patient_id', 'created_at']);
            $table->index(['organization_id', 'created_at']);
        });

        Constraint::in('clinic_payment_accounts', 'provider', ['stripe']);
        Constraint::check('client_payments', 'positive_amount', 'amount_cents > 0');
        Constraint::in('client_payments', 'status', ['succeeded', 'processing', 'failed', 'needs_client']);
        Constraint::check('client_payments', 'failed_has_reason', "status NOT IN ('failed', 'needs_client') OR failure_reason IS NOT NULL");
        Constraint::check('payment_customers', 'valid_card_last4', "card_last4 IS NULL OR card_last4 ~ '^[0-9]{4}$'");

        foreach (self::TABLES as $table) {
            RowLevelSecurity::enable($table);
            DB::statement("CREATE TRIGGER {$table}_set_updated_at BEFORE UPDATE ON {$table} FOR EACH ROW EXECUTE FUNCTION set_updated_at()");
        }

        // a database that already has the built-in roles (a live one) gets billing.charge on them; a new one installs them as always
        if (DB::table('roles')->whereNull('organization_id')->where('is_system', true)->exists()) {
            (new InstallSystemRoles)->handle();
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::TABLES) as $table) {
            Schema::dropIfExists($table);
        }
    }
};
