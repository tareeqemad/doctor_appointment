<?php

namespace App\Support\Database;

use Illuminate\Support\Facades\DB;

/**
 * Constraints Laravel's schema builder can't declare. Used by migrations right after
 * Schema::create(), so each table's full definition lives in one migration.
 */
class Constraint
{
    /**
     * The column only accepts these values: {table}_{column}_enum.
     *
     * The list is written out in each migration (not read from the PHP enum) so a migration
     * always builds the same schema. ModelRelationsTest checks the lists still match the enums.
     *
     * @param  list<string>  $values
     */
    public static function in(string $table, string $column, array $values): void
    {
        $list = implode(', ', array_map(fn (string $value) => "'{$value}'", $values));

        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_{$column}_enum CHECK ({$column} IN ({$list}))");
    }

    /** A named CHECK: {table}_{name}. */
    public static function check(string $table, string $name, string $condition): void
    {
        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_{$name} CHECK ({$condition})");
    }

    /** A unique index that only covers some rows, e.g. one primary phone per patient. */
    public static function uniqueWhere(string $table, string $name, string $columns, string $where): void
    {
        DB::statement("CREATE UNIQUE INDEX {$table}_{$name} ON {$table} ({$columns}) WHERE {$where}");
    }

    /**
     * {table}.{column} points at a table with shared rows (organization_id NULL = every organization).
     * A composite foreign key can't protect that, so a trigger refuses another organization's row.
     * The function guard_shared_reference() is created in the prepare_postgres migration.
     */
    public static function sameOrganization(string $table, string $column, string $referencedTable): void
    {
        DB::statement("CREATE TRIGGER {$table}_{$column}_same_organization
            BEFORE INSERT OR UPDATE OF {$column} ON {$table}
            FOR EACH ROW EXECUTE FUNCTION guard_shared_reference('{$column}', '{$referencedTable}')");
    }
}
