<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * What the current clinic offers: its specialties and its features. The code asks for a feature
 * (CorePkg::featureEnabled, clinic_has()), never for a specialty or a clinic by name, so a new
 * specialty or a clinic's exception is data, not code (docs/DATABASE.md, Specialties and features).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION core_pkg.specialty_offered(p_code varchar) RETURNS boolean
            LANGUAGE sql STABLE SET search_path = public AS $$
                SELECT EXISTS (
                    SELECT FROM organization_specialties offered JOIN specialties specialty ON specialty.id = offered.specialty_id
                    WHERE offered.organization_id = core_pkg.current_organization_id() AND specialty.code = p_code
                )
            $$
        SQL);
        DB::statement("COMMENT ON FUNCTION core_pkg.specialty_offered IS 'Whether the current clinic offers a specialty (by code).'");

        // A clinic's own exception wins; otherwise its plan must include the feature (when plans gate it)
        // and, when specialties bring it, the clinic must offer one of them.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION core_pkg.feature_enabled(p_code varchar) RETURNS boolean
            LANGUAGE sql STABLE SET search_path = public AS $$
                SELECT COALESCE((
                    SELECT COALESCE(
                        (SELECT exception.is_enabled FROM organization_features exception
                         WHERE exception.organization_id = core_pkg.current_organization_id() AND exception.feature = p_code),
                        (NOT feature.is_plan_gated OR EXISTS (
                            SELECT FROM subscriptions current JOIN plan_features included ON included.plan_id = current.plan_id AND included.feature = p_code
                            WHERE current.organization_id = core_pkg.current_organization_id() AND current.status <> 'cancelled'
                        ))
                        AND (NOT EXISTS (SELECT FROM specialty_features brought WHERE brought.feature = p_code) OR EXISTS (
                            SELECT FROM specialty_features brought JOIN organization_specialties offered ON offered.specialty_id = brought.specialty_id
                            WHERE brought.feature = p_code AND offered.organization_id = core_pkg.current_organization_id()
                        ))
                    )
                    FROM features feature WHERE feature.code = p_code
                ), false)
            $$
        SQL);
        DB::statement("COMMENT ON FUNCTION core_pkg.feature_enabled IS 'Whether the current clinic has a feature: its own exception, else its plan (when plans gate it) and its specialties (when specialties bring it).'");
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS core_pkg.feature_enabled(varchar)');
        DB::statement('DROP FUNCTION IF EXISTS core_pkg.specialty_offered(varchar)');
    }
};
