<?php

use App\Support\Database\Constraint;
use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The business that runs the platform: its staff, the plans it sells, each clinic's subscription
 * and the metered usage (AI minutes, SMS) that costs us money.
 *
 * platform_staff   who can open the platform console (never patient data)
 * plans            price per provider per month, what is included, trial length
 * plan_features    which features a plan unlocks
 * subscriptions    a clinic's plan over time; one that is not cancelled per clinic
 * usage_records    one row per clinic, metric and month (the agent adds to it as it works)
 *
 * Money is in cents (integers). Stripe ids are filled in once Stripe Billing is connected.
 * Clinics may read their own subscription, never change it (each table's migration revokes the rest).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_staff', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->string('role', 20);
            $table->boolean('is_active')->default(true);
            $table->auditColumns();

            $table->comment('Who can open the platform console, and as what. Clinic roles never reach it.');
        });

        Constraint::in('platform_staff', 'role', ['owner', 'billing', 'support']);

        DB::statement('REVOKE ALL ON platform_staff FROM '.RowLevelSecurity::RUNTIME_ROLE);   // not visible to clinics at all
        Stamps::on('platform_staff');
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_staff');
    }
};
