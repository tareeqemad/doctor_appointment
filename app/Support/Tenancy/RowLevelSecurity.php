<?php

namespace App\Support\Tenancy;

use Illuminate\Support\Facades\DB;

/**
 * Postgres Row Level Security for tenant-owned tables.
 *
 * Policies apply to the app_runtime role (the role the web app and queue workers use).
 * Migrations run as the table owner, which is not subject to these policies.
 * The tenant is set per transaction: set_config('app.organization_id', ?, true).
 */
class RowLevelSecurity
{
    public const RUNTIME_ROLE = 'app_runtime';

    public const SETTING = 'app.organization_id';

    /** Restrict a table to rows of the current organization. */
    public static function enable(string $table, string $column = 'organization_id', bool $allowsSharedRows = false): void
    {
        $current = "NULLIF(current_setting('".self::SETTING."', true), '')::bigint";
        $using = $allowsSharedRows
            ? "({$column} IS NULL OR {$column} = {$current})"
            : "({$column} = {$current})";

        DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
        DB::statement("DROP POLICY IF EXISTS tenant_isolation ON {$table}");
        DB::statement(sprintf(
            'CREATE POLICY tenant_isolation ON %s TO %s USING %s WITH CHECK (%s = %s)',
            $table, self::RUNTIME_ROLE, $using, $column, $current,
        ));
    }

    public static function disable(string $table): void
    {
        DB::statement("DROP POLICY IF EXISTS tenant_isolation ON {$table}");
        DB::statement("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY");
    }

    /** Insert-only tables: the app may read and add rows, never change or remove them. */
    public static function appendOnly(string $table): void
    {
        DB::statement(sprintf('REVOKE UPDATE, DELETE, TRUNCATE ON %s FROM %s', $table, self::RUNTIME_ROLE));
    }
}
