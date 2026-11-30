<?php

use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Turns on Row Level Security for every tenant-owned table, and makes the history
 * tables insert-only for the app role.
 */
return new class extends Migration
{
    /** Tables where organization_id NULL marks a row shared by every organization. */
    private const SHARED_ROW_TABLES = ['roles', 'ai_prompts'];

    private const APPEND_ONLY_TABLES = [
        'audit_logs',
        'audit_logs_default',
        'appointment_status_changes',
        'appointment_stage_changes',
        'task_events',
        'patient_consents',
        'patient_messages',
        'agent_messages',
        'agent_tool_calls',
    ];

    public function up(): void
    {
        foreach ($this->tenantTables() as $table) {
            RowLevelSecurity::enable($table, allowsSharedRows: in_array($table, self::SHARED_ROW_TABLES, true));
        }

        RowLevelSecurity::enable('organizations', column: 'id');

        foreach (self::APPEND_ONLY_TABLES as $table) {
            RowLevelSecurity::appendOnly($table);
        }
    }

    public function down(): void
    {
        foreach ([...$this->tenantTables(), 'organizations'] as $table) {
            RowLevelSecurity::disable($table);
        }
    }

    /**
     * Every table (partition parents included, partitions excluded) with an organization_id column.
     *
     * @return list<string>
     */
    private function tenantTables(): array
    {
        return DB::table('information_schema.columns as c')
            ->join('pg_class as t', 't.relname', '=', 'c.table_name')
            ->where('c.table_schema', 'public')
            ->where('c.column_name', 'organization_id')
            ->where('t.relispartition', false)
            ->whereIn('t.relkind', ['r', 'p'])
            ->orderBy('c.table_name')
            ->pluck('c.table_name')
            ->unique()
            ->values()
            ->all();
    }
};
