<?php

use App\Support\Database\Constraint;
use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique()->comment('starter');
            $table->string('name', 100)->comment('Starter');
            $table->string('description', 300)->nullable();
            $table->integer('price_per_provider_cents')->comment('per provider per month');
            $table->integer('included_ai_minutes')->comment('per provider per month');
            $table->integer('included_sms_segments')->comment('per provider per month');
            $table->integer('ai_minute_overage_cents');
            $table->integer('sms_segment_overage_cents');
            $table->smallInteger('trial_days')->default(14);
            $table->smallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true)->comment('retired plans stay for existing subscriptions');
            $table->string('stripe_price_id', 100)->nullable()->unique();
            $table->auditColumns();

            $table->comment('What we sell: price per provider and what is included. Locked once a clinic is on it.');
        });

        Constraint::check('plans', 'valid_amounts', 'price_per_provider_cents >= 0 AND included_ai_minutes >= 0 AND included_sms_segments >= 0 AND ai_minute_overage_cents >= 0 AND sms_segment_overage_cents >= 0 AND trial_days >= 0');

        /**
         * A plan's price terms never change once a clinic has subscribed (Stripe treats prices the same
         * way): what a clinic pays, and every past month's revenue, stays what it was. A new price is a
         * new plan; the old one is retired (is_active = false). Name, description, trial and features
         * stay editable. SECURITY DEFINER so the check sees every clinic's subscriptions.
         */
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION platform_pkg.plans_lock_prices_in_use() RETURNS trigger
            LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
            BEGIN
                IF (NEW.price_per_provider_cents, NEW.included_ai_minutes, NEW.included_sms_segments, NEW.ai_minute_overage_cents, NEW.sms_segment_overage_cents)
                   IS DISTINCT FROM
                   (OLD.price_per_provider_cents, OLD.included_ai_minutes, OLD.included_sms_segments, OLD.ai_minute_overage_cents, OLD.sms_segment_overage_cents)
                   AND EXISTS (SELECT 1 FROM subscriptions WHERE plan_id = OLD.id) THEN
                    RAISE EXCEPTION 'Plan % has subscriptions: its price terms cannot change', OLD.code
                        USING ERRCODE = 'restrict_violation';
                END IF;
                RETURN NEW;
            END $$
        SQL);
        DB::statement("COMMENT ON FUNCTION platform_pkg.plans_lock_prices_in_use IS 'Trigger: a plan''s price and what it includes are locked once a clinic is on it.'");

        DB::statement('CREATE TRIGGER plans_lock_prices_in_use BEFORE UPDATE ON plans FOR EACH ROW EXECUTE FUNCTION platform_pkg.plans_lock_prices_in_use()');

        DB::statement('REVOKE INSERT, UPDATE, DELETE, TRUNCATE ON plans FROM '.RowLevelSecurity::RUNTIME_ROLE);   // kept by the platform console: clinics only read it
        Stamps::on('plans');
    }

    public function down(): void
    {
        Schema::dropIfExists('plans');
        DB::statement('DROP FUNCTION IF EXISTS platform_pkg.plans_lock_prices_in_use()');
    }
};
