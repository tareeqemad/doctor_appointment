<?php

use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Postgres-only features the schema depends on: btree_gist (overlap constraints)
 * and the app_runtime role that RLS policies apply to.
 *
 * The login the app uses in production is created by ops and granted app_runtime.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            throw new RuntimeException('Clinic Desk requires PostgreSQL (RLS and exclusion constraints). See README.');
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

        // updated_at always comes from the database clock (a trigger per table, see the RLS migration).
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION set_updated_at() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                NEW.updated_at := now();
                RETURN NEW;
            END $$
        SQL);

        // Used by Constraint::sameOrganization(): a row may point at a shared row (organization_id NULL)
        // or at a row of its own organization, never at another organization's row.
        // SECURITY DEFINER so the check also sees rows that RLS hides from app_runtime.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION guard_shared_reference() RETURNS trigger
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
                        USING ERRCODE = '23503';
                END IF;

                RETURN NEW;
            END $$
        SQL);
    }

    public function down(): void
    {
        $role = RowLevelSecurity::RUNTIME_ROLE;

        DB::statement('DROP FUNCTION IF EXISTS guard_shared_reference()');
        DB::statement('DROP FUNCTION IF EXISTS set_updated_at()');
        DB::statement("ALTER DEFAULT PRIVILEGES IN SCHEMA public REVOKE SELECT, INSERT, UPDATE, DELETE ON TABLES FROM {$role}");
        DB::statement("ALTER DEFAULT PRIVILEGES IN SCHEMA public REVOKE USAGE, SELECT ON SEQUENCES FROM {$role}");
    }
};
