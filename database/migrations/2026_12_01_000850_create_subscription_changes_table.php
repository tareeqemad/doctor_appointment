<?php

use App\Support\Database\Constraint;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every change to what a subscription is (status, plan, seats), kept by the database (subscriptionHistory):
        // a month's recurring revenue, trials that became paying, clinics that left, all read from here.
        Schema::create('subscription_changes', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('subscription_id', 'subscriptions', 'cascade');
            $table->foreignId('plan_id')->comment('its prices never change once used (platform_pkg.plans_lock_prices_in_use)')->constrained()->restrictOnDelete();
            $table->string('status', 20);
            $table->smallInteger('provider_seats');
            $table->timestampTz('changed_at')->useCurrent();

            $table->index(['subscription_id', 'changed_at']);
            $table->index('changed_at');

            $table->comment('Every change to a subscription, kept: the platform\'s revenue over time is read from here.');
        });
        Constraint::in('subscription_changes', 'status', ['trialing', 'active', 'past_due', 'paused', 'cancelled']);

        RowLevelSecurity::enable('subscription_changes');
        RowLevelSecurity::appendOnly('subscription_changes');   // history: rows are added, never changed
        DB::statement('REVOKE INSERT, UPDATE, DELETE, TRUNCATE ON subscription_changes FROM '.RowLevelSecurity::RUNTIME_ROLE);   // kept by the platform console: clinics only read it
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_changes');
    }
};
