<?php

use App\Support\Database\Constraint;
use App\Support\Database\CorePkg;
use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('constant_details', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->foreignId('constant_id')->index()->constrained()->restrictOnDelete();
            $table->string('code', 50)->comment('patient_sick');
            $table->string('name', 150)->comment('Patient is sick');
            $table->smallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true)->comment('retired values stay for old records');
            $table->auditColumns();

            $table->unique(['organization_id', 'constant_id', 'code']);
            $table->index(['organization_id', 'constant_id', 'sort_order']);

            $table->comment('The values of a lookup list, editable per clinic; retired values keep their name.');
        });

        Constraint::check('constant_details', 'valid_sort_order', 'sort_order >= 0');

        RowLevelSecurity::enable('constant_details');
        Stamps::on('constant_details');

        // The name a lookup list shows for a code, for queries and procedures that print a stored code
        // (cancellation reason, referral source...). The current clinic's list: RLS applies. CorePkg::lookupName
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION core_pkg.lookup_name(p_list varchar, p_code varchar) RETURNS varchar
            LANGUAGE sql STABLE SET search_path = public AS $$
                SELECT detail.name FROM constant_details detail JOIN constants list ON list.id = detail.constant_id
                WHERE list.code = p_list AND detail.code = p_code AND detail.organization_id = core_pkg.current_organization_id()
            $$
        SQL);
        DB::statement("COMMENT ON FUNCTION core_pkg.lookup_name IS 'The name the current clinic''s lookup list shows for a code (cancellation reason, referral source...). CorePkg::lookupName.'");
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS core_pkg.lookup_name(varchar, varchar)');
        Schema::dropIfExists('constant_details');
    }
};
