<?php

use App\Support\Database\Constraint;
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
        // Which insurance each provider accepts: checked before a slot is offered.
        Schema::create('payer_provider', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('payer_id', 'payers', 'cascade');
            $table->tenantForeignId('provider_id', 'providers', 'cascade');
            $table->tenantForeignId('location_id', 'locations')->nullable()->comment('NULL = every location');
            $table->boolean('is_in_network')->default(true);
            $table->date('starts_on')->nullable()->comment('NULL = since always');
            $table->date('ends_on')->nullable()->comment('NULL = still valid');
            $table->auditColumns();

            $table->comment('Which insurance each provider accepts, checked before a time is offered.');
        });

        // A contract with a payer, per provider and location, can't have two overlapping periods.
        DB::statement("ALTER TABLE payer_provider ADD CONSTRAINT payer_provider_no_overlap EXCLUDE USING gist (
            payer_id WITH =, provider_id WITH =, COALESCE(location_id, 0) WITH =, daterange(starts_on, ends_on, '[]') WITH &&
        )");
        Constraint::check('payer_provider', 'dates_in_order', 'ends_on IS NULL OR starts_on IS NULL OR ends_on >= starts_on');

        RowLevelSecurity::enable('payer_provider');
        Stamps::on('payer_provider');
    }

    public function down(): void
    {
        Schema::dropIfExists('payer_provider');
    }
};
