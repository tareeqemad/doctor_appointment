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
        // When each location's front desk is open, a span per weekday (none = closed that day). Working
        // time is counted in these hours, closures skipped (BusinessClock): how long a visit request
        // waits for an answer. Provider schedules are separate: when patients can be seen.
        Schema::create('location_hours', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            // covered by the unique below
            $table->tenantForeignId('location_id', 'locations', 'cascade', index: false);
            $table->smallInteger('day_of_week')->comment('0 = Sunday … 6 = Saturday');
            $table->time('opens_at');
            $table->time('closes_at');
            $table->auditColumns();

            $table->unique(['location_id', 'day_of_week']);

            $table->comment('When a location is open, per weekday.');
        });
        Constraint::check('location_hours', 'valid_day', 'day_of_week BETWEEN 0 AND 6');
        Constraint::check('location_hours', 'times_in_order', 'opens_at < closes_at');

        RowLevelSecurity::enable('location_hours');
        Stamps::on('location_hours');
    }

    public function down(): void
    {
        Schema::dropIfExists('location_hours');
    }
};
