<?php

use App\Support\Database\Constraint;
use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The clinic's own patient-flow steps for a visit: Arrived, In exam room, With provider, Checkout.
        Schema::create('visit_stages', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('location_id', 'locations', index: false)->nullable()->comment('NULL = every location');
            $table->string('name', 50);
            $table->smallInteger('sort_order');
            $table->char('color', 7)->nullable();
            $table->boolean('is_waiting')->default(false)->comment('counts towards wait time');
            $table->boolean('is_terminal')->default(false);
            $table->boolean('is_active')->default(true);
            $table->auditColumns();

            $table->unique(['organization_id', 'location_id', 'name'])->nullsNotDistinct();

            $table->comment('The clinic\'s own front-desk flow for a visit (arrived, roomed...), editable in Settings.');
        });
        Constraint::check('visit_stages', 'valid_sort_order', 'sort_order >= 0');
        Constraint::check('visit_stages', 'valid_color', "color IS NULL OR color ~ '^#[0-9A-Fa-f]{6}$'");

        RowLevelSecurity::enable('visit_stages');
        Stamps::on('visit_stages');
    }

    public function down(): void
    {
        Schema::dropIfExists('visit_stages');
    }
};
