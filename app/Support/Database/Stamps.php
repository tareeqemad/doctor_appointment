<?php

namespace App\Support\Database;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The database stamps every row it keeps, so models and Actions never set these themselves:
 * updated_at from its clock (core_pkg.set_updated_at; created_at defaults to now()) and, on a table
 * with author columns, who created and who last changed the row (core_pkg.set_authors, from
 * core_pkg.current_user_id). Call Stamps::on() in every table's migration, after its create.
 */
class Stamps
{
    public static function on(string $table): void
    {
        DB::statement("CREATE TRIGGER {$table}_set_updated_at BEFORE UPDATE ON {$table} FOR EACH ROW EXECUTE FUNCTION core_pkg.set_updated_at()");

        if (Schema::hasColumn($table, 'created_by_user_id')) {
            DB::statement("CREATE TRIGGER {$table}_set_authors BEFORE INSERT OR UPDATE ON {$table} FOR EACH ROW EXECUTE FUNCTION core_pkg.set_authors()");
        }
    }
}
