<?php

use App\Support\Database\Constraint;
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
            $table->timestampTz('cancelled_at')->nullable();
            $table->string('cancellation_reason', 300)->nullable();
            $table->string('stripe_subscription_id', 100)->nullable()->unique();
            $table->auditColumns();
        });

        // Every change to what a subscription is (status, plan, seats), kept by the database (subscriptionHistory):
        // a month's recurring revenue, trials that became paying, clinics that left, all read from here.
        Schema::create('subscription_changes', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('subscription_id', 'subscriptions', 'cascade');
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();   // its prices never change once used (plans_lock_prices_in_use)
            $table->string('status', 20);
            $table->smallInteger('provider_seats');
            $table->timestampTz('changed_at')->useCurrent();

            $table->index(['subscription_id', 'changed_at']);
            $table->index('changed_at');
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
        Constraint::in('subscriptions', 'status', ['trialing', 'active', 'past_due', 'paused', 'cancelled']);
        Constraint::in('subscription_changes', 'status', ['trialing', 'active', 'past_due', 'paused', 'cancelled']);
        Constraint::in('usage_records', 'metric', ['ai_minutes', 'sms_segments']);

        Constraint::check('plans', 'valid_amounts', 'price_per_provider_cents >= 0 AND included_ai_minutes >= 0 AND included_sms_segments >= 0 AND ai_minute_overage_cents >= 0 AND sms_segment_overage_cents >= 0 AND trial_days >= 0');
        Constraint::check('subscriptions', 'valid_seats', 'provider_seats > 0');
        Constraint::check('subscriptions', 'valid_period', 'current_period_ends_on > current_period_starts_on');
        Constraint::check('subscriptions', 'trial_has_end', "status <> 'trialing' OR trial_ends_on IS NOT NULL");
        Constraint::check('subscriptions', 'cancelled_has_time', "(status = 'cancelled') = (cancelled_at IS NOT NULL)");
        Constraint::check('usage_records', 'valid_month', 'EXTRACT(DAY FROM month_starts_on) = 1');
        Constraint::check('usage_records', 'valid_quantity', 'quantity >= 0');
        Constraint::uniqueWhere('subscriptions', 'one_current', 'organization_id', "status <> 'cancelled'");

        $this->lockPricesInUse();
        $this->subscriptionHistory();
    }

    /** A subscription's every state, written by the database itself on each insert and change: never forgotten, never edited. */
    private function subscriptionHistory(): void
    {
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION subscriptions_history() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP = 'INSERT' OR (NEW.status, NEW.plan_id, NEW.provider_seats) IS DISTINCT FROM (OLD.status, OLD.plan_id, OLD.provider_seats) THEN
                    INSERT INTO subscription_changes (organization_id, subscription_id, plan_id, status, provider_seats)
                    VALUES (NEW.organization_id, NEW.id, NEW.plan_id, NEW.status, NEW.provider_seats);
                END IF;
                RETURN NEW;
            END $$
        SQL);

        DB::statement('CREATE TRIGGER subscriptions_history AFTER INSERT OR UPDATE ON subscriptions FOR EACH ROW EXECUTE FUNCTION subscriptions_history()');
    }

    /**
     * A plan's price terms never change once a clinic has subscribed (Stripe treats prices the same
     * way): what a clinic pays, and every past month's revenue, stays what it was. A new price is a
     * new plan; the old one is retired (is_active = false). Name, description, trial and features
     * stay editable. SECURITY DEFINER so the check sees every clinic's subscriptions.
     */
    private function lockPricesInUse(): void
    {
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION plans_lock_prices_in_use() RETURNS trigger
            LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
            BEGIN
                IF (NEW.price_per_provider_cents, NEW.included_ai_minutes, NEW.included_sms_segments, NEW.ai_minute_overage_cents, NEW.sms_segment_overage_cents)
                   IS DISTINCT FROM
                   (OLD.price_per_provider_cents, OLD.included_ai_minutes, OLD.included_sms_segments, OLD.ai_minute_overage_cents, OLD.sms_segment_overage_cents)
                   AND EXISTS (SELECT 1 FROM subscriptions WHERE plan_id = OLD.id) THEN
                    RAISE EXCEPTION 'plan % has subscriptions: its price terms cannot change', OLD.code
                        USING ERRCODE = 'restrict_violation';
                END IF;
                RETURN NEW;
            END $$
        SQL);

        DB::statement('CREATE TRIGGER plans_lock_prices_in_use BEFORE UPDATE ON plans FOR EACH ROW EXECUTE FUNCTION plans_lock_prices_in_use()');
    }

    public function down(): void
    {
        Schema::dropIfExists('usage_records');
        Schema::dropIfExists('subscription_changes');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('plan_features');
        Schema::dropIfExists('plans');
        Schema::dropIfExists('platform_staff');
        DB::statement('DROP FUNCTION IF EXISTS plans_lock_prices_in_use()');
        DB::statement('DROP FUNCTION IF EXISTS subscriptions_history()');
    }
};
