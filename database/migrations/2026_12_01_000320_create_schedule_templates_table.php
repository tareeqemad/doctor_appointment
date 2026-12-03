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
        Schema::create('schedule_templates', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->ulid('ulid')->unique();
            $table->tenantForeignId('provider_id', 'providers');
            $table->tenantForeignId('location_id', 'locations');
            $table->string('name', 100);
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->smallInteger('repeat_every_weeks')->default(1);
            $table->boolean('is_date_override')->default(false)->comment('replaces the normal template on these dates');
            $table->auditColumns();

            $table->comment('A provider\'s week at a location: the pattern their bookable time comes from.');
        });
        Constraint::check('schedule_templates', 'dates_in_order', 'ends_on IS NULL OR ends_on >= starts_on');
        Constraint::check('schedule_templates', 'valid_repeat', 'repeat_every_weeks >= 1');

        RowLevelSecurity::enable('schedule_templates');
        Stamps::on('schedule_templates');
    }

    public function down(): void
    {
        Schema::dropIfExists('schedule_templates');
    }
};
