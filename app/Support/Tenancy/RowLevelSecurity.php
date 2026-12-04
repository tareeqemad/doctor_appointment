<?php

namespace App\Support\Tenancy;

use App\Support\Database\ClinicalPkg;
use App\Support\Database\CorePkg;
use Illuminate\Support\Facades\DB;

/**
 * Postgres Row Level Security for tenant-owned tables.
 *
 * Policies apply to the app_runtime role (the role the web app and queue workers use).
 * Migrations run as the table owner, which is not subject to these policies.
 * The current organization comes from the session (core_pkg.current_organization_id), which only
 * CorePkg::enterOrganization sets: per request (ResolveOrganization / TenantContext) or per transaction.
 */
class RowLevelSecurity
{
    public const RUNTIME_ROLE = 'app_runtime';

    /**
     * Restrict a table to rows of the current organization.
     *
     * With $allowsSharedRows, rows whose organization_id is NULL (built-in roles, default prompts)
     * can be read by everyone but written by no tenant: reading and writing get separate policies.
     */
    public static function enable(string $table, string $column = 'organization_id', bool $allowsSharedRows = false): void
    {
        $own = "{$column} = ".CorePkg::CURRENT_ORGANIZATION;
        $role = self::RUNTIME_ROLE;

        self::reset($table);
        DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");

        if (! $allowsSharedRows) {
            DB::statement("CREATE POLICY tenant_isolation ON {$table} TO {$role} USING ({$own}) WITH CHECK ({$own})");

            return;
        }

        DB::statement("CREATE POLICY tenant_read ON {$table} FOR SELECT TO {$role} USING ({$column} IS NULL OR {$own})");
        DB::statement("CREATE POLICY tenant_insert ON {$table} FOR INSERT TO {$role} WITH CHECK ({$own})");
        DB::statement("CREATE POLICY tenant_update ON {$table} FOR UPDATE TO {$role} USING ({$own}) WITH CHECK ({$own})");
        DB::statement("CREATE POLICY tenant_delete ON {$table} FOR DELETE TO {$role} USING ({$own})");
    }

    /**
     * Clinical records: rows of the current organization that the acting user may read for their
     * specialty (clinical_pkg.visible_specialties: a sensitive specialty is for its own clinicians only).
     * The table carries specialty_id, filled by the database from the visit.
     */
    public static function clinical(string $table): void
    {
        $visible = 'organization_id = '.CorePkg::CURRENT_ORGANIZATION.' AND '.ClinicalPkg::CAN_SEE_ROW_SPECIALTY;

        self::reset($table);
        DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
        DB::statement('CREATE POLICY clinical_access ON '.$table.' TO '.self::RUNTIME_ROLE." USING ({$visible}) WITH CHECK ({$visible})");
    }

    public static function disable(string $table): void
    {
        self::reset($table);
        DB::statement("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY");
    }

    /**
     * History tables: the app may add rows, never change or remove them, except the listed
     * columns that record what happened later (e.g. a message's delivery status).
     *
     * @param  list<string>  $updatableColumns
     */
    public static function appendOnly(string $table, array $updatableColumns = []): void
    {
        $role = self::RUNTIME_ROLE;

        DB::statement("REVOKE UPDATE, DELETE, TRUNCATE ON {$table} FROM {$role}");

        if ($updatableColumns !== []) {
            DB::statement(sprintf('GRANT UPDATE (%s) ON %s TO %s', implode(', ', $updatableColumns), $table, $role));
        }
    }

    /**
     * A partition must only be reached through its parent (which has the policies and grants).
     * Run this for every new partition, e.g. the monthly audit_logs partitions.
     */
    public static function protectPartition(string $partition): void
    {
        DB::statement(sprintf('REVOKE ALL ON %s FROM %s', $partition, self::RUNTIME_ROLE));
        DB::statement("ALTER TABLE {$partition} ENABLE ROW LEVEL SECURITY");
    }

    private static function reset(string $table): void
    {
        foreach (['tenant_isolation', 'tenant_read', 'tenant_insert', 'tenant_update', 'tenant_delete'] as $policy) {
            DB::statement("DROP POLICY IF EXISTS {$policy} ON {$table}");
        }
    }
}
