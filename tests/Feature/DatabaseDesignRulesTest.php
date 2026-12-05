<?php

namespace Tests\Feature;

use App\Enums\Feature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The rules every table, column and function follows (docs/DATABASE.md §2 and §3), checked against the
 * catalog so a new migration can't quietly break them. Each exception is listed here with its reason.
 */
class DatabaseDesignRulesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Columns ending in _id that are deliberately not foreign keys.
     *
     * @var array<string, string>
     */
    private const ID_COLUMNS_WITHOUT_FOREIGN_KEY = [
        'sessions.user_id' => 'Laravel framework table',
        'external_references.record_id' => 'Polymorphic: any imported record (record_type names the table)',
        'data_import_rows.record_id' => 'Polymorphic: the record an import row created (record_type names the table)',
        'tasks.subject_id' => 'Polymorphic: what the task is about (subject_type names the table)',
    ];

    /** Clinical records: who may read them follows their specialty (RowLevelSecurity::clinical). */
    private const CLINICAL_TABLES = ['progress_notes', 'progress_note_addenda', 'patient_diagnoses', 'appointment_diagnoses', 'patient_measure_scores'];

    /** Tables whose ids are kept as plain values: the audit trail outlives the rows it describes. */
    private const TABLES_WITHOUT_FOREIGN_KEYS = ['audit_logs'];

    public function test_every_database_function_lives_in_a_package(): void
    {
        $outside = DB::select(<<<'SQL'
            SELECT n.nspname || '.' || p.proname AS name FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace
            WHERE n.nspname NOT IN ('pg_catalog', 'information_schema') AND n.nspname NOT LIKE '%\_pkg'
              AND NOT EXISTS (SELECT FROM pg_depend d WHERE d.objid = p.oid AND d.deptype = 'e')
        SQL);

        $this->assertSame([], array_column($outside, 'name'), 'A function belongs in its area\'s package ({area}_pkg).');
    }

    public function test_every_function_that_reads_tables_pins_its_search_path(): void
    {
        $unpinned = DB::select(<<<'SQL'
            SELECT n.nspname || '.' || p.proname AS name
            FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace JOIN pg_language l ON l.oid = p.prolang
            WHERE n.nspname LIKE '%\_pkg' AND (l.lanname = 'plpgsql' OR p.prosecdef)
              AND NOT EXISTS (SELECT FROM unnest(p.proconfig) setting WHERE setting LIKE 'search_path=%')
        SQL);

        $this->assertSame([], array_column($unpinned, 'name'), 'Add SET search_path = public, so a caller\'s search_path can\'t change which table it reads.');
    }

    public function test_every_package_function_is_described_and_names_its_parameters_p_(): void
    {
        $functions = DB::select(<<<'SQL'
            SELECT n.nspname || '.' || p.proname AS name, obj_description(p.oid, 'pg_proc') AS description,
                   array_to_string(p.proargnames[1:p.pronargs], ',') AS parameters
            FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace
            WHERE n.nspname LIKE '%\_pkg'
            ORDER BY 1
        SQL);

        $undescribed = collect($functions)->whereNull('description')->pluck('name')->all();
        $badlyNamed = collect($functions)
            ->filter(fn (object $function) => collect(explode(',', (string) $function->parameters))->filter()->reject(fn (string $parameter) => str_starts_with($parameter, 'p_'))->isNotEmpty())
            ->pluck('name')->all();

        $this->assertSame([], $undescribed, 'Add COMMENT ON FUNCTION next to the function: what it does, in a sentence.');
        $this->assertSame([], $badlyNamed, 'Name every parameter p_{what}, so it never reads like a column.');
    }

    public function test_every_refusal_from_a_package_function_carries_an_errcode(): void
    {
        $functions = DB::select(<<<'SQL'
            SELECT n.nspname || '.' || p.proname AS name, p.prosrc AS source
            FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace
            WHERE n.nspname LIKE '%\_pkg' AND p.prosrc ILIKE '%RAISE EXCEPTION%'
        SQL);

        $withoutCode = collect($functions)
            ->filter(fn (object $function) => collect(preg_split('/;/', $function->source))
                ->filter(fn (string $statement) => stripos($statement, 'RAISE EXCEPTION') !== false)
                ->contains(fn (string $statement) => stripos($statement, 'ERRCODE') === false))
            ->pluck('name')->values()->all();

        $this->assertSame([], $withoutCode, 'End each RAISE EXCEPTION with USING ERRCODE (check_violation, foreign_key_violation...), so DatabaseRefusal shows its sentence.');
    }

    public function test_every_table_says_what_it_holds(): void
    {
        $undescribed = DB::select(<<<'SQL'
            SELECT c.relname AS name FROM pg_class c
            WHERE c.relnamespace = 'public'::regnamespace AND c.relkind IN ('r', 'p') AND NOT c.relispartition
              AND c.relname <> 'migrations' AND obj_description(c.oid, 'pg_class') IS NULL
            ORDER BY 1
        SQL);

        $this->assertSame([], array_column($undescribed, 'name'), 'Add $table->comment(\'...\') to the table\'s migration: what one row is.');
    }

    public function test_inside_a_clinic_a_specialty_is_always_one_the_clinic_offers(): void
    {
        $unchecked = DB::select(<<<'SQL'
            SELECT c.relname AS name FROM pg_class c
            WHERE c.relnamespace = 'public'::regnamespace AND c.relkind IN ('r', 'p') AND NOT c.relispartition
              AND c.relname <> 'organization_specialties'
              AND EXISTS (SELECT FROM pg_attribute a WHERE a.attrelid = c.oid AND a.attname = 'specialty_id' AND NOT a.attisdropped)
              AND EXISTS (SELECT FROM pg_attribute a WHERE a.attrelid = c.oid AND a.attname = 'organization_id' AND NOT a.attisdropped)
              AND NOT EXISTS (
                  SELECT FROM pg_constraint fk
                  WHERE fk.conrelid = c.oid AND fk.contype = 'f' AND fk.confrelid = 'organization_specialties'::regclass
                    AND (SELECT array_agg(attname::text ORDER BY attname) FROM pg_attribute WHERE attrelid = c.oid AND attnum = ANY (fk.conkey)) = ARRAY['organization_id', 'specialty_id']
              )
            ORDER BY 1
        SQL);

        $this->assertSame([], array_column($unchecked, 'name'), 'Point (organization_id, specialty_id) at organization_specialties, so the database keeps a clinic to its own specialties.');
    }

    public function test_clinical_records_are_read_only_by_who_their_specialty_allows(): void
    {
        $policies = collect(DB::select(<<<'SQL'
            SELECT c.relname AS name, string_agg(pg_get_expr(p.polqual, p.polrelid), ' | ') AS rules, count(*) AS policies
            FROM pg_policy p JOIN pg_class c ON c.oid = p.polrelid
            GROUP BY c.relname
        SQL))->keyBy('name');

        foreach (self::CLINICAL_TABLES as $table) {
            $this->assertTrue(Schema::hasColumn($table, 'specialty_id'), "{$table} carries its specialty.");
            $this->assertSame(1, (int) $policies[$table]->policies, "{$table} has one policy: RowLevelSecurity::clinical().");
            $this->assertStringContainsString('clinical_pkg.visible_specialties()', $policies[$table]->rules, "{$table}: RowLevelSecurity::clinical().");
        }

        $clinicalElsewhere = $policies->filter(fn (object $policy) => str_contains($policy->rules, 'visible_specialties'))->keys()->diff(self::CLINICAL_TABLES)->values()->all();
        $this->assertSame([], $clinicalElsewhere, 'A new clinical table: add it to CLINICAL_TABLES.');
    }

    public function test_the_features_table_and_the_feature_enum_name_the_same_features(): void
    {
        $inDatabase = DB::table('features')->orderBy('code')->pluck('is_plan_gated', 'code')->map(fn ($gated) => (bool) $gated)->all();
        $inCode = collect(Feature::cases())->sortBy('value')->mapWithKeys(fn (Feature $feature) => [$feature->value => $feature->isPlanGated()])->all();

        $this->assertSame($inCode, $inDatabase, 'Add the feature to both the features migration and App\Enums\Feature.');
    }

    public function test_every_tenant_table_has_row_level_security_and_a_policy(): void
    {
        $unprotected = DB::select(<<<'SQL'
            SELECT c.relname AS name FROM pg_class c
            WHERE c.relnamespace = 'public'::regnamespace AND c.relkind IN ('r', 'p') AND NOT c.relispartition
              AND EXISTS (SELECT FROM pg_attribute a WHERE a.attrelid = c.oid AND a.attname = 'organization_id' AND NOT a.attisdropped)
              AND (NOT c.relrowsecurity OR NOT EXISTS (SELECT FROM pg_policy WHERE polrelid = c.oid))
        SQL);

        $this->assertSame([], array_column($unprotected, 'name'), 'Call RowLevelSecurity::enable() in the table\'s migration.');
    }

    public function test_the_database_stamps_the_time_and_authors_of_every_row(): void
    {
        $unstamped = DB::select(<<<'SQL'
            SELECT c.relname || ' (' || stamp.column_name || ')' AS name
            FROM pg_class c
            CROSS JOIN (VALUES ('updated_at', 'core_pkg.set_updated_at'), ('created_by_user_id', 'core_pkg.set_authors')) AS stamp (column_name, function_name)
            WHERE c.relnamespace = 'public'::regnamespace AND c.relkind IN ('r', 'p') AND NOT c.relispartition
              AND EXISTS (SELECT FROM pg_attribute a WHERE a.attrelid = c.oid AND a.attname = stamp.column_name AND NOT a.attisdropped)
              AND NOT EXISTS (SELECT FROM pg_trigger t WHERE t.tgrelid = c.oid AND t.tgfoid = stamp.function_name::regproc)
            ORDER BY 1
        SQL);

        $this->assertSame([], array_column($unstamped, 'name'), 'Call Stamps::on() in the table migration.');
    }

    public function test_every_id_column_is_a_foreign_key_and_ids_from_other_systems_say_so(): void
    {
        $columns = DB::select(<<<'SQL'
            SELECT c.relname || '.' || a.attname AS name, c.relname AS table_name, a.attname AS column_name
            FROM pg_attribute a JOIN pg_class c ON c.oid = a.attrelid
            WHERE c.relnamespace = 'public'::regnamespace AND c.relkind IN ('r', 'p') AND NOT c.relispartition
              AND a.attnum > 0 AND NOT a.attisdropped AND a.attname LIKE '%\_id'
              AND NOT EXISTS (SELECT FROM pg_constraint k WHERE k.conrelid = c.oid AND k.contype = 'f' AND a.attnum = ANY (k.conkey))
            ORDER BY 1
        SQL);

        $unexplained = collect($columns)
            ->reject(fn (object $column) => in_array($column->table_name, self::TABLES_WITHOUT_FOREIGN_KEYS, true))
            ->reject(fn (object $column) => array_key_exists($column->name, self::ID_COLUMNS_WITHOUT_FOREIGN_KEY))
            ->reject(fn (object $column) => str_starts_with($column->column_name, 'external_') || str_starts_with($column->column_name, 'stripe_'))
            ->pluck('name')->all();

        $this->assertSame([], $unexplained, 'A column ending in _id references a table. An id from another system starts with external_ (or stripe_).');
    }

    public function test_a_tenant_row_points_at_another_tenant_row_through_its_organization(): void
    {
        $unguarded = DB::select(<<<'SQL'
            SELECT k.conname AS name FROM pg_constraint k
            WHERE k.contype = 'f' AND k.connamespace = 'public'::regnamespace
              AND EXISTS (SELECT FROM pg_attribute a WHERE a.attrelid = k.conrelid AND a.attname = 'organization_id')
              AND EXISTS (SELECT FROM pg_attribute a WHERE a.attrelid = k.confrelid AND a.attname = 'organization_id')
              AND NOT EXISTS (SELECT FROM pg_attribute a WHERE a.attrelid = k.conrelid AND a.attname = 'organization_id' AND a.attnum = ANY (k.conkey))
              AND NOT EXISTS (
                  SELECT FROM pg_trigger t, pg_attribute a
                  WHERE t.tgrelid = k.conrelid AND a.attrelid = k.conrelid AND a.attnum = k.conkey[1]
                    AND pg_get_triggerdef(t.oid) LIKE '%core_pkg.guard_same_organization(''' || a.attname || '''%'
              )
            ORDER BY 1
        SQL);

        $this->assertSame([], array_column($unguarded, 'name'), 'Use $table->tenantForeignId() (a composite key), or Constraint::sameOrganization() for a row that may be shared.');
    }

    public function test_the_schema_calls_each_thing_by_one_name(): void
    {
        $names = DB::select(<<<'SQL'
            SELECT table_name AS name, table_name AS own_name FROM information_schema.tables WHERE table_schema = 'public'
            UNION
            SELECT table_name || '.' || column_name, column_name FROM information_schema.columns WHERE table_schema = 'public'
        SQL);

        $mixed = collect($names)
            ->filter(fn (object $name) => preg_match('/(^|_)(clinics?|clients?)(_|$)/', $name->own_name) && ! str_starts_with($name->own_name, 'api_client'))
            ->pluck('name')->sort()->values()->all();

        $this->assertSame([], $mixed, 'The database says patient (not client) and organization (not clinic); the screens may say otherwise.');
    }
}
