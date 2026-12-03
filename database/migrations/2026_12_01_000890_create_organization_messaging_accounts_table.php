<?php

use App\Support\Database\Constraint;
use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Each clinic texts from its own Twilio account, under its own BAA: on only with a number and a confirmed BAA.
        Schema::create('organization_messaging_accounts', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('provider', 20)->default('twilio');
            $table->string('account_sid', 34);
            $table->text('auth_token')->comment('encrypted');
            $table->string('account_name', 100)->nullable();
            $table->tenantForeignId('organization_phone_number_id', 'organization_phone_numbers')->nullable();
            $table->string('status', 10)->default('off')->comment('off | on | paused (texting watches itself and pauses with a reason)');
            $table->string('paused_reason', 200)->nullable();
            $table->integer('balance_cents')->nullable();
            $table->char('balance_currency', 3)->nullable();
            $table->timestampTz('checked_at')->nullable();
            $table->timestampTz('baa_confirmed_at')->nullable();
            $table->foreignId('baa_confirmed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->auditColumns();

            $table->unique('organization_id');

            $table->comment('A clinic\'s texting account (its own provider account and number).');
        });
        Constraint::in('organization_messaging_accounts', 'provider', ['twilio']);
        Constraint::in('organization_messaging_accounts', 'status', ['off', 'on', 'paused']);
        Constraint::check('organization_messaging_accounts', 'valid_account_sid', "account_sid ~ '^AC[0-9a-f]{32}$'");
        Constraint::check('organization_messaging_accounts', 'on_has_number_and_baa', "status = 'off' OR (organization_phone_number_id IS NOT NULL AND baa_confirmed_at IS NOT NULL)");
        Constraint::check('organization_messaging_accounts', 'paused_has_reason', "(status = 'paused') = (paused_reason IS NOT NULL)");

        RowLevelSecurity::enable('organization_messaging_accounts');
        Stamps::on('organization_messaging_accounts');
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_messaging_accounts');
    }
};
