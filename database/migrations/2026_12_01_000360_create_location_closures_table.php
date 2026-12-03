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
        Schema::create('location_closures', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->ulid('ulid')->unique();
            $table->tenantForeignId('location_id', 'locations')->nullable()->comment('NULL = every location');
            $table->string('name', 100);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->auditColumns();

            // the closures still to come (Time off, BusinessClock)
            $table->index(['organization_id', 'ends_on']);

            $table->comment('Days a location is closed (holidays).');
        });
        Constraint::check('location_closures', 'dates_in_order', 'ends_on >= starts_on');

        RowLevelSecurity::enable('location_closures');
        Stamps::on('location_closures');
    }

    public function down(): void
    {
        Schema::dropIfExists('location_closures');
    }
};
