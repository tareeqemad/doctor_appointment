<?php

use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Postgres-only features the schema depends on: btree_gist (overlap constraints), the app_runtime
 * role that RLS policies apply to, and core_pkg, the schema that holds the general functions.
 *
 * The login the app uses in production is created by ops and granted app_runtime.
 */
return new class extends Migration
{
    /** Each package and what it holds (see docs/DATABASE.md, Packages). */
    private const PACKAGES = [
        'core_pkg' => 'General functions every table uses: the current clinic, the updated_at clock, same-clinic checks, finding the clinic of a request',
        'scheduling_pkg' => 'Appointments: the time a visit blocks, who attends a session, a session type fits its people',
        'clinical_pkg' => 'Clinical records: who may read them, a signed progress note is final, the diagnoses of a merged chart move, a measure is scored',
        'billing_pkg' => 'Billing: superbills numbered per clinic, a session on one issued superbill at most',
        'agent_pkg' => 'Pulse, the AI agent: a conversation takes its location from the number called',
        'audit_pkg' => 'The HIPAA audit trail: each row hash-chained to the previous row of its clinic',
        'platform_pkg' => 'The platform business: plan prices locked once sold, every subscription change kept',
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            throw new RuntimeException('Vistora requires PostgreSQL (RLS and exclusion constraints). See README.');
        }

        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');

        $role = RowLevelSecurity::RUNTIME_ROLE;

        DB::statement("DO \$\$ BEGIN
            IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname = '{$role}') THEN
                CREATE ROLE {$role} NOLOGIN;
            END IF;
        END \$\$");

        // Lets the migrating role switch to app_runtime (SET ROLE), which the RLS tests rely on.
        DB::statement("GRANT {$role} TO CURRENT_USER");
        DB::statement("GRANT USAGE ON SCHEMA public TO {$role}");
        DB::statement("ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO {$role}");
        DB::statement("ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT USAGE, SELECT ON SEQUENCES TO {$role}");

        // The packages: one schema per area, holding that area's database functions. A function is always
        // called by its full name (scheduling_pkg.attendance_for), never through search_path.
        // Each build starts from empty packages: migrate:fresh drops the tables but not the functions, and
        // an old function would survive or block its new version. This runs first, so no table needs them yet.
        foreach (array_keys(self::PACKAGES) as $package) {
            DB::statement("DROP SCHEMA IF EXISTS {$package} CASCADE");
            DB::statement("CREATE SCHEMA {$package}");
            DB::statement("GRANT USAGE ON SCHEMA {$package} TO {$role}");
            DB::statement("COMMENT ON SCHEMA {$package} IS '".self::PACKAGES[$package]."'");
        }

        // The clinic this connection works for (set by ResolveOrganization / TenantContext); NULL when none,
        // so no tenant row matches. Every RLS policy reads it. A plain STABLE SQL function: the planner inlines it.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION core_pkg.current_organization_id() RETURNS bigint
            LANGUAGE sql STABLE PARALLEL SAFE
            RETURN NULLIF(current_setting('app.organization_id', true), '')::bigint
        SQL);
        DB::statement("COMMENT ON FUNCTION core_pkg.current_organization_id IS 'The clinic this connection works for (app.organization_id, set by CorePkg::enterOrganization); NULL when none, so no tenant row matches. Every RLS policy reads it.'");

        // The user acting on this connection (set when someone signs in: CorePkg::actAs); NULL for the
        // AI agent, jobs and imports. Procedures and triggers read it, so the code never passes it in.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION core_pkg.current_user_id() RETURNS bigint
            LANGUAGE sql STABLE PARALLEL SAFE
            RETURN NULLIF(current_setting('app.user_id', true), '')::bigint
        SQL);
        DB::statement("COMMENT ON FUNCTION core_pkg.current_user_id IS 'The user acting on this connection (app.user_id, set by CorePkg::actAs); NULL for the AI agent, jobs and imports.'");

        // updated_at always comes from the database clock (a trigger per table: Stamps::on in its migration).
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION core_pkg.set_updated_at() RETURNS trigger LANGUAGE plpgsql SET search_path = public AS $$
            BEGIN
                NEW.updated_at := now();
                RETURN NEW;
            END $$
        SQL);
        DB::statement("COMMENT ON FUNCTION core_pkg.set_updated_at IS 'Trigger (Stamps::on): updated_at always comes from the database clock.'");

        // Who created and who last changed a row come from the acting user (Stamps::on,
        // on every table with author columns). A change with no user (a job) keeps an author it names itself.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION core_pkg.set_authors() RETURNS trigger LANGUAGE plpgsql SET search_path = public AS $$
            BEGIN
                IF TG_OP = 'INSERT' THEN
                    NEW.created_by_user_id := COALESCE(NEW.created_by_user_id, core_pkg.current_user_id());
                    NEW.updated_by_user_id := COALESCE(NEW.updated_by_user_id, NEW.created_by_user_id);
                ELSE
                    NEW.created_by_user_id := OLD.created_by_user_id;
                    NEW.updated_by_user_id := COALESCE(core_pkg.current_user_id(),
                        CASE WHEN NEW.updated_by_user_id IS DISTINCT FROM OLD.updated_by_user_id THEN NEW.updated_by_user_id END);
                END IF;
                RETURN NEW;
            END $$
        SQL);
        DB::statement("COMMENT ON FUNCTION core_pkg.set_authors IS 'Trigger (Stamps::on): created_by_user_id and updated_by_user_id come from the acting user; a change with no user keeps an author it names itself.'");

        // Used by Constraint::sameOrganization(): a row may point at a shared row (organization_id NULL)
        // or at a row of its own organization, never at another organization's row.
        // SECURITY DEFINER so the check also sees rows that RLS hides from app_runtime.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION core_pkg.guard_same_organization() RETURNS trigger
            LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
            DECLARE
                referenced_id bigint := (to_jsonb(NEW) ->> TG_ARGV[0])::bigint;
                referenced_organization_id bigint;
            BEGIN
                IF referenced_id IS NULL THEN
                    RETURN NEW;
                END IF;

                EXECUTE format('SELECT organization_id FROM %I WHERE id = $1', TG_ARGV[1])
                    INTO referenced_organization_id USING referenced_id;

                IF referenced_organization_id IS NOT NULL AND referenced_organization_id <> NEW.organization_id THEN
                    RAISE EXCEPTION '%.% points at % % of another organization', TG_TABLE_NAME, TG_ARGV[0], TG_ARGV[1], referenced_id
                        USING ERRCODE = 'foreign_key_violation';
                END IF;

                RETURN NEW;
            END $$
        SQL);
        DB::statement("COMMENT ON FUNCTION core_pkg.guard_same_organization IS 'Trigger (Constraint::sameOrganization): a row may point at a shared row or at a row of its own clinic, never at another clinic''s row.'");
    }

    public function down(): void
    {
        $role = RowLevelSecurity::RUNTIME_ROLE;

        foreach (array_reverse(array_keys(self::PACKAGES)) as $package) {
            DB::statement("DROP SCHEMA IF EXISTS {$package} CASCADE");
        }
        DB::statement("ALTER DEFAULT PRIVILEGES IN SCHEMA public REVOKE SELECT, INSERT, UPDATE, DELETE ON TABLES FROM {$role}");
        DB::statement("ALTER DEFAULT PRIVILEGES IN SCHEMA public REVOKE USAGE, SELECT ON SEQUENCES FROM {$role}");
    }
};
