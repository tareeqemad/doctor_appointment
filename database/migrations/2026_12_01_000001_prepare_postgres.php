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
    }

    public function down(): void
    {
        $role = RowLevelSecurity::RUNTIME_ROLE;

        DB::statement("ALTER DEFAULT PRIVILEGES IN SCHEMA public REVOKE SELECT, INSERT, UPDATE, DELETE ON TABLES FROM {$role}");
        DB::statement("ALTER DEFAULT PRIVILEGES IN SCHEMA public REVOKE USAGE, SELECT ON SEQUENCES FROM {$role}");
    }
};
