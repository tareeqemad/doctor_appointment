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

            $table->comment('A clinic\'s subscription: its plan, seats and status. The price is computed, never stored.');
        });
        Constraint::in('subscriptions', 'status', ['trialing', 'active', 'past_due', 'paused', 'cancelled']);
        Constraint::check('subscriptions', 'valid_seats', 'provider_seats > 0');
        Constraint::check('subscriptions', 'valid_period', 'current_period_ends_on > current_period_starts_on');
        Constraint::check('subscriptions', 'trial_has_end', "status <> 'trialing' OR trial_ends_on IS NOT NULL");
        Constraint::check('subscriptions', 'cancelled_has_time', "(status = 'cancelled') = (cancelled_at IS NOT NULL)");
        Constraint::uniqueWhere('subscriptions', 'one_current', 'organization_id', "status <> 'cancelled'");

        /** A subscription's every state, written by the database itself on each insert and change: never forgotten, never edited. */
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION platform_pkg.subscriptions_history() RETURNS trigger
            LANGUAGE plpgsql SET search_path = public AS $$
            BEGIN
                IF TG_OP = 'INSERT' OR (NEW.status, NEW.plan_id, NEW.provider_seats) IS DISTINCT FROM (OLD.status, OLD.plan_id, OLD.provider_seats) THEN
                    INSERT INTO subscription_changes (organization_id, subscription_id, plan_id, status, provider_seats)
                    VALUES (NEW.organization_id, NEW.id, NEW.plan_id, NEW.status, NEW.provider_seats);
                END IF;
                RETURN NEW;
            END $$
        SQL);
        DB::statement("COMMENT ON FUNCTION platform_pkg.subscriptions_history IS 'Trigger: every change to a subscription is kept in subscription_changes.'");

        DB::statement('CREATE TRIGGER subscriptions_history AFTER INSERT OR UPDATE ON subscriptions FOR EACH ROW EXECUTE FUNCTION platform_pkg.subscriptions_history()');

        RowLevelSecurity::enable('subscriptions');
        DB::statement('REVOKE INSERT, UPDATE, DELETE, TRUNCATE ON subscriptions FROM '.RowLevelSecurity::RUNTIME_ROLE);   // kept by the platform console: clinics only read it
        Stamps::on('subscriptions');
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
        DB::statement('DROP FUNCTION IF EXISTS platform_pkg.subscriptions_history()');
    }
};
