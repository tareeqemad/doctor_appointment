<?php

use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Row Level Security for every tenant-owned table, insert-only history tables, and the few
 * look-ups that must find the organization before one is known.
 */
return new class extends Migration
{
    /** Tables where organization_id NULL marks a row shared by every organization (read-only for tenants). */
    private const SHARED_ROW_TABLES = ['roles', 'ai_prompts'];

    /** History tables, with the columns that may still be filled in later. */
    private const APPEND_ONLY_TABLES = [
        'audit_logs' => [],
        'appointment_stage_changes' => [],
        'patient_consents' => [],
        'agent_messages' => [],
        'patient_messages' => ['status', 'sent_at', 'external_message_id', 'updated_by_user_id', 'updated_at'],
        'agent_tool_calls' => ['status', 'result', 'appointment_id', 'duration_ms', 'updated_by_user_id', 'updated_at'],
    ];

    public function up(): void
    {
        foreach ($this->tenantTables() as $table) {
            RowLevelSecurity::enable($table, allowsSharedRows: in_array($table, self::SHARED_ROW_TABLES, true));
        }

        RowLevelSecurity::enable('organizations', column: 'id');

        $this->auditLogPolicies();

        foreach (self::APPEND_ONLY_TABLES as $table => $updatableColumns) {
            RowLevelSecurity::appendOnly($table, $updatableColumns);
        }

        $this->tenantLookups();

        // updated_at from the database clock on every table that has one (gfc's UPDATE_DATE = sysdate).
        foreach ($this->tablesWithColumn('updated_at') as $table) {
            DB::statement("CREATE TRIGGER {$table}_set_updated_at BEFORE UPDATE ON {$table} FOR EACH ROW EXECUTE FUNCTION set_updated_at()");
        }
    }

    public function down(): void
    {
        foreach (['tenant_for_api_token(char)', 'tenant_for_access_token(char)', 'tenant_for_inbound_number(varchar)', 'organizations_for_user(bigint)'] as $function) {
            DB::statement("DROP FUNCTION IF EXISTS {$function}");
        }

        foreach ($this->tablesWithColumn('updated_at') as $table) {
            DB::statement("DROP TRIGGER IF EXISTS {$table}_set_updated_at ON {$table}");
        }

        foreach ([...$this->tenantTables(), 'organizations'] as $table) {
            RowLevelSecurity::disable($table);
        }
    }

    /**
     * Sign-in events have no organization yet, so the log accepts rows with organization_id NULL
     * (written, never read back by tenants). Partitions are only reachable through the parent.
     */
    private function auditLogPolicies(): void
    {
        $own = 'organization_id = '.RowLevelSecurity::CURRENT;
        $role = RowLevelSecurity::RUNTIME_ROLE;

        DB::statement('DROP POLICY tenant_isolation ON audit_logs');
        DB::statement("CREATE POLICY tenant_read ON audit_logs FOR SELECT TO {$role} USING ({$own})");
        DB::statement("CREATE POLICY tenant_insert ON audit_logs FOR INSERT TO {$role} WITH CHECK (organization_id IS NULL OR {$own})");

        RowLevelSecurity::protectPartition('audit_logs_default');
    }

    /**
     * Requests that arrive before we know the clinic: an API call (its token), a patient link,
     * a call or text to a clinic number, and a user choosing a clinic after signing in.
     * Each function returns only organization ids, and only for an exact match.
     */
    private function tenantLookups(): void
    {
        $functions = [
            'tenant_for_api_token(p_token_hash char) RETURNS bigint' => 'SELECT organization_id FROM api_clients WHERE token_hash = p_token_hash AND is_active',
            'tenant_for_access_token(p_token_hash char) RETURNS bigint' => 'SELECT organization_id FROM patient_access_tokens WHERE token_hash = p_token_hash AND revoked_at IS NULL AND expires_at > now()',
            'tenant_for_inbound_number(p_number varchar) RETURNS TABLE (organization_id bigint, location_id bigint)' => 'SELECT organization_id, location_id FROM clinic_phone_numbers WHERE number = p_number AND is_active',
            'organizations_for_user(p_user_id bigint) RETURNS SETOF bigint' => 'SELECT organization_id FROM organization_user WHERE user_id = p_user_id AND is_active',
        ];

        foreach ($functions as $signature => $query) {
            DB::statement("CREATE OR REPLACE FUNCTION {$signature} LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS \$\$ {$query} \$\$");

            $name = strstr($signature, ' RETURNS', true);
            $types = preg_replace('/p_\w+ /', '', $name);
            DB::statement("REVOKE ALL ON FUNCTION {$types} FROM PUBLIC");
            DB::statement("GRANT EXECUTE ON FUNCTION {$types} TO ".RowLevelSecurity::RUNTIME_ROLE);
        }
    }

    /** @return list<string> */
    private function tenantTables(): array
    {
        return $this->tablesWithColumn('organization_id');
    }

    /**
     * Our tables (partition parents included, partitions excluded) that have the column.
     *
     * @return list<string>
     */
    private function tablesWithColumn(string $column): array
    {
        return DB::table('information_schema.columns as c')
            ->join('pg_class as t', 't.relname', '=', 'c.table_name')
            ->where('c.table_schema', 'public')
            ->where('c.column_name', $column)
            ->whereNotIn('c.table_name', ['migrations', 'jobs', 'job_batches', 'failed_jobs', 'cache', 'cache_locks', 'sessions'])
            ->where('t.relispartition', false)
            ->whereIn('t.relkind', ['r', 'p'])
            ->orderBy('c.table_name')
            ->pluck('c.table_name')
            ->unique()
            ->values()
            ->all();
    }
};
