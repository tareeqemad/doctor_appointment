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
        Schema::create('schedule_template_blocks', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('schedule_template_id', 'schedule_templates', 'cascade');
            $table->smallInteger('day_of_week')->comment('0 = Sunday … 6 = Saturday');
            $table->time('start_time')->comment('local to the location');
            $table->time('end_time');
            $table->string('block_type', 20)->comment('open | reserved | same_day_hold | non_bookable');
            $table->jsonb('appointment_categories')->nullable()->comment('allowed categories when reserved: ["new_patient", …]');
            $table->smallInteger('max_concurrent')->default(1)->comment('wave scheduling');
            $table->smallInteger('max_overbook')->default(0)->comment('staff only');
            $table->integer('release_minutes_before')->nullable()->comment('hold becomes open this long before');
            $table->boolean('can_agent_book')->default(true);
            $table->boolean('can_patient_book')->default(false);
            $table->string('label', 50)->nullable()->comment('Lunch, Admin time');
            $table->auditColumns();

            $table->comment('Time blocks inside a schedule template, with what may be booked in them.');
        });
        Constraint::in('schedule_template_blocks', 'block_type', ['open', 'reserved', 'same_day_hold', 'non_bookable']);
        Constraint::check('schedule_template_blocks', 'valid_day', 'day_of_week BETWEEN 0 AND 6');
        Constraint::check('schedule_template_blocks', 'times_in_order', 'end_time > start_time');
        Constraint::check('schedule_template_blocks', 'valid_capacity', 'max_concurrent BETWEEN 1 AND 10 AND max_overbook BETWEEN 0 AND 10');
        Constraint::check('schedule_template_blocks', 'valid_categories', "appointment_categories IS NULL OR appointment_categories <@ '[\"new_patient\", \"follow_up\", \"procedure\", \"annual\", \"same_day\"]'::jsonb");

        // Blocks of one template may not overlap on the same weekday.
        DB::statement("ALTER TABLE schedule_template_blocks ADD CONSTRAINT schedule_template_blocks_no_overlap EXCLUDE USING gist (
            schedule_template_id WITH =, day_of_week WITH =,
            tsrange('2000-01-01'::date + start_time, '2000-01-01'::date + end_time) WITH &&
        )");
        Constraint::check('schedule_template_blocks', 'valid_release', 'release_minutes_before IS NULL OR release_minutes_before >= 0');

        RowLevelSecurity::enable('schedule_template_blocks');
        Stamps::on('schedule_template_blocks');
    }

    public function down(): void
    {
        Schema::dropIfExists('schedule_template_blocks');
    }
};
