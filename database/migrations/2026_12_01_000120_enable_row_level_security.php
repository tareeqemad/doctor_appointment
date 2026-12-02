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
        'progress_note_addenda' => [],
        'agent_messages' => [],
        'patient_messages' => ['status', 'sent_at', 'send_after', 'external_message_id', 'triaged_at', 'updated_by_user_id', 'updated_at'],
        'agent_tool_calls' => ['status', 'result', 'appointment_id', 'duration_ms', 'updated_by_user_id', 'updated_at'],
        'subscription_changes' => [],
    ];

    /** Kept by the platform console (its own database login); clinics may only read them. */
    private const PLATFORM_READ_ONLY_TABLES = ['plans', 'plan_features', 'subscriptions', 'subscription_changes', 'platform_message_wordings'];

    /** Not visible to clinics at all. */
    private const PLATFORM_ONLY_TABLES = ['platform_staff'];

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

        $this->platformTables();

        $this->tenantLookups();

        // updated_at from the database clock on every table that has one (gfc's UPDATE_DATE = sysdate).
        foreach ($this->tablesWithColumn('updated_at') as $table) {
            DB::statement("CREATE TRIGGER {$table}_set_updated_at BEFORE UPDATE ON {$table} FOR EACH ROW EXECUTE FUNCTION set_updated_at()");
        }
    }

    public function down(): void
    {
        foreach (['tenant_for_api_token(char)', 'tenant_for_access_token(char)', 'tenant_for_booking_page(char)', 'tenant_for_inbound_number(varchar)', 'tenant_for_sent_text(varchar)', 'organizations_for_user(bigint)'] as $function) {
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

    private function platformTables(): void
    {
        $role = RowLevelSecurity::RUNTIME_ROLE;

        foreach (self::PLATFORM_READ_ONLY_TABLES as $table) {
            DB::statement("REVOKE INSERT, UPDATE, DELETE, TRUNCATE ON {$table} FROM {$role}");
        }

        foreach (self::PLATFORM_ONLY_TABLES as $table) {
            DB::statement("REVOKE ALL ON {$table} FROM {$role}");
        }

        // A login is never deleted: someone who leaves loses their clinic link (organization_user.is_active).
        // It keeps every "who did it" (created_by_user_id, approved_by_user_id …) pointing at a real person,
        // and it is why those ~150 foreign keys need no index of their own: nothing ever checks them on delete.
        DB::statement("REVOKE DELETE, TRUNCATE ON users FROM {$role}");
    }

    /**
     * Requests that arrive before we know the clinic: an API call (its token), a patient link,
     * a call or text to a clinic number, and a user choosing a clinic after signing in.
     * Each function returns only what identifies the organization (the clinic chooser also needs
     * its public id and name), and only for an exact match.
     */
    private function tenantLookups(): void
    {
        $functions = [
            'tenant_for_api_token(p_token_hash char) RETURNS bigint' => 'SELECT organization_id FROM api_clients WHERE token_hash = p_token_hash AND is_active',
            'tenant_for_access_token(p_token_hash char) RETURNS bigint' => 'SELECT organization_id FROM patient_access_tokens WHERE token_hash = p_token_hash AND revoked_at IS NULL AND expires_at > now()',
            'tenant_for_inbound_number(p_number varchar) RETURNS TABLE (organization_id bigint, location_id bigint)' => 'SELECT organization_id, location_id FROM clinic_phone_numbers WHERE number = p_number AND is_active',
            'tenant_for_sent_text(p_external_id varchar) RETURNS bigint' => "SELECT organization_id FROM patient_messages WHERE external_message_id = p_external_id AND direction = 'outbound' LIMIT 1",
            'tenant_for_booking_page(p_ulid char) RETURNS bigint' => 'SELECT id FROM organizations WHERE ulid = p_ulid AND is_active',
            'organizations_for_user(p_user_id bigint) RETURNS TABLE (organization_id bigint, ulid char(26), name varchar)' => 'SELECT o.id, o.ulid, o.name FROM organization_user m JOIN organizations o ON o.id = m.organization_id WHERE m.user_id = p_user_id AND m.is_active AND o.is_active ORDER BY o.name',
        ];

        foreach ($functions as $signature => $query) {
            $name = strstr($signature, ' RETURNS', true);
            $types = preg_replace('/p_\w+ /', '', $name);

            // Dropped first: migrate:fresh keeps functions, and a changed return type can't be replaced.
            DB::statement("DROP FUNCTION IF EXISTS {$types}");
            DB::statement("CREATE FUNCTION {$signature} LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS \$\$ {$query} \$\$");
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
