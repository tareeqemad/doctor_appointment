<?php

use App\Support\Database\Constraint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The business that runs the platform: its staff, the plans it sells, each clinic's subscription
 * and the metered usage (AI minutes, SMS) that costs us money.
 *
 * platform_staff   who can open the platform console (never patient data)
 * plans            price per provider per month, what is included, trial length
 * plan_features    which features a plan unlocks
 * subscriptions    a clinic's plan over time; one that is not canceled per clinic
 * usage_records    one row per clinic, metric and month (the agent adds to it as it works)
 *
 * Money is in cents (integers). Stripe ids are filled in once Stripe Billing is connected.
 * Clinics may read their own subscription, never change it (see the RLS migration).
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
        });

        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();                    // starter
            $table->string('name', 100);                             // Starter
            $table->string('description', 300)->nullable();
            $table->integer('price_per_provider_cents');             // per provider per month
            $table->integer('included_ai_minutes');                  // per provider per month
            $table->integer('included_sms_segments');                // per provider per month
            $table->integer('ai_minute_overage_cents');
            $table->integer('sms_segment_overage_cents');
            $table->smallInteger('trial_days')->default(14);
            $table->smallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);             // retired plans stay for existing subscriptions
            $table->string('stripe_price_id', 100)->nullable()->unique();
            $table->auditColumns();
        });

        Schema::create('plan_features', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $table->string('feature', 30);
            $table->auditColumns();

            $table->unique(['plan_id', 'feature']);
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->foreignId('plan_id')->index()->constrained()->restrictOnDelete();
            $table->string('status', 20);
            $table->smallInteger('provider_seats');
            $table->date('trial_ends_on')->nullable();
            $table->date('current_period_starts_on');
            $table->date('current_period_ends_on');
            $table->timestampTz('canceled_at')->nullable();
            $table->string('cancellation_reason', 300)->nullable();
            $table->string('stripe_subscription_id', 100)->nullable()->unique();
            $table->auditColumns();
        });

        Schema::create('usage_records', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('metric', 20);
            $table->date('month_starts_on');
            $table->integer('quantity')->default(0);
            $table->auditColumns();

            $table->unique(['organization_id', 'metric', 'month_starts_on']);
        });

        Constraint::in('platform_staff', 'role', ['owner', 'billing', 'support']);
        Constraint::in('plan_features', 'feature', ['voice_agent', 'sms_agent', 'web_booking', 'data_import', 'api_access']);
        Constraint::in('subscriptions', 'status', ['trialing', 'active', 'past_due', 'paused', 'canceled']);
        Constraint::in('usage_records', 'metric', ['ai_minutes', 'sms_segments']);

        Constraint::check('plans', 'valid_amounts', 'price_per_provider_cents >= 0 AND included_ai_minutes >= 0 AND included_sms_segments >= 0 AND ai_minute_overage_cents >= 0 AND sms_segment_overage_cents >= 0 AND trial_days >= 0');
        Constraint::check('subscriptions', 'valid_seats', 'provider_seats > 0');
        Constraint::check('subscriptions', 'valid_period', 'current_period_ends_on > current_period_starts_on');
        Constraint::check('subscriptions', 'trial_has_end', "status <> 'trialing' OR trial_ends_on IS NOT NULL");
        Constraint::check('subscriptions', 'canceled_has_time', "(status = 'canceled') = (canceled_at IS NOT NULL)");
        Constraint::check('usage_records', 'valid_month', 'EXTRACT(DAY FROM month_starts_on) = 1');
        Constraint::check('usage_records', 'valid_quantity', 'quantity >= 0');
        Constraint::uniqueWhere('subscriptions', 'one_current', 'organization_id', "status <> 'canceled'");
    }

    public function down(): void
    {
        Schema::dropIfExists('usage_records');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('plan_features');
        Schema::dropIfExists('plans');
        Schema::dropIfExists('platform_staff');
    }
};
