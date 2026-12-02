<?php

use App\Support\Database\Constraint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How a provider's week is built. Availability is computed from these tables on request;
 * slots are never stored (docs/DATABASE.md §5.3).
 */
return new class extends Migration
{
    public function up(): void
    {
        // A form the clinic sends its clients: an intake questionnaire, a consent or policy to sign. What it asks
        // is in its versions: a version once sent never changes, so each answer reads against what it answered.
        Schema::create('form_templates', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->ulid('ulid')->unique();
            $table->string('name', 100);
            $table->boolean('is_for_new_clients')->default(false);  // sent by itself to each person of a new client's first session
            $table->boolean('is_active')->default(true);
            $table->auditColumns();

            $table->unique(['organization_id', 'name']);
        });

        Schema::create('form_template_versions', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('form_template_id', 'form_templates', index: false);   // the unique index below covers it
            $table->smallInteger('version');
            $table->jsonb('fields');                                 // what it asks, in order: [{key, type, label, help, required, options}] (FormFieldType)
            $table->boolean('needs_signature')->default(false);      // signed with their typed name and a drawn signature
            $table->auditColumns();

            $table->unique(['organization_id', 'form_template_id', 'version']);
            $table->unique(['organization_id', 'id', 'form_template_id']);   // lets a sent form check its version is its form's
        });

        Schema::create('appointment_types', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('name', 100);
            $table->string('code', 20);
            $table->string('category', 20);                          // new_patient | follow_up | procedure | annual | same_day
            $table->string('audience', 10)->default('individual');   // TypeAudience: individual | couple | family (who its sessions are for)
            $table->smallInteger('default_duration_minutes');
            $table->smallInteger('buffer_before_minutes')->default(0);
            $table->smallInteger('buffer_after_minutes')->default(0);
            $table->string('allowed_visit_mode', 15)->default('in_person');  // in_person | telehealth | either
            $table->char('color', 7)->nullable();
            $table->integer('min_notice_minutes')->default(0);
            $table->smallInteger('max_days_ahead')->default(180);
            $table->smallInteger('recall_interval_days')->nullable();
            $table->boolean('is_referral_required')->default(false);
            $table->boolean('is_prior_auth_required')->default(false);
            $table->string('approval_policy', 15)->default('new_patients');  // ApprovalPolicy: which Pulse and online bookings wait for staff approval
            $table->boolean('can_agent_book')->default(true);
            $table->boolean('can_patient_book')->default(false);     // offered on the clinic's online booking page
            $table->boolean('is_active')->default(true);
            $table->auditColumns();

            $table->unique(['organization_id', 'code']);
        });

        Schema::create('appointment_type_provider', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('appointment_type_id', 'appointment_types', 'cascade');
            $table->tenantForeignId('provider_id', 'providers', 'cascade');
            $table->smallInteger('duration_minutes')->nullable();    // NULL = type default
            $table->auditColumns();

            $table->unique(['appointment_type_id', 'provider_id']);
        });

        // What the patient says ("Back pain"); the agent maps it to a reason, the reason picks the type.
        Schema::create('visit_reasons', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('name', 150);
            $table->tenantForeignId('appointment_type_id', 'appointment_types');
            $table->string('urgency', 10)->default('routine');       // routine | soon | same_day
            $table->tenantForeignId('intake_form_template_id', 'form_templates')->nullable();
            $table->boolean('is_staff_review_required')->default(false);
            $table->boolean('can_agent_book')->default(true);
            $table->boolean('is_active')->default(true);
            $table->auditColumns();

            $table->unique(['organization_id', 'name']);
            $table->unique(['organization_id', 'id', 'appointment_type_id']);   // lets rows check reason and type agree
        });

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
            $table->boolean('is_date_override')->default(false);     // replaces the normal template on these dates
            $table->auditColumns();
        });

        Schema::create('schedule_template_blocks', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('schedule_template_id', 'schedule_templates', 'cascade');
            $table->smallInteger('day_of_week');                     // 0 = Sunday … 6 = Saturday
            $table->time('start_time');                              // local to the location
            $table->time('end_time');
            $table->string('block_type', 20);                        // open | reserved | same_day_hold | non_bookable
            $table->jsonb('appointment_categories')->nullable();     // allowed categories when reserved: ["new_patient", …]
            $table->smallInteger('max_concurrent')->default(1);      // wave scheduling
            $table->smallInteger('max_overbook')->default(0);        // staff only
            $table->integer('release_minutes_before')->nullable();   // hold becomes open this long before
            $table->boolean('can_agent_book')->default(true);
            $table->boolean('can_patient_book')->default(false);
            $table->string('label', 50)->nullable();                 // Lunch, Admin time
            $table->auditColumns();
        });

        Schema::create('scheduling_rules', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('provider_id', 'providers')->nullable();            // NULL = whole organization
            $table->tenantForeignId('appointment_type_id', 'appointment_types')->nullable();
            $table->string('rule_type', 40);                         // max_per_period | only_between | not_after | min_gap
            $table->smallInteger('max_count')->nullable();
            $table->string('per_period', 10)->nullable();            // session | day | week
            $table->jsonb('params')->default('{}');
            $table->boolean('is_active')->default(true);
            $table->auditColumns();
        });

        // A whole day off is stored as the clinic-time midnights converted to UTC by the app.
        Schema::create('provider_absences', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->ulid('ulid')->unique();
            $table->tenantForeignId('provider_id', 'providers', index: false);
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->string('reason', 150)->nullable();
            $table->auditColumns();

            $table->index(['organization_id', 'provider_id', 'starts_at']);
        });

        Schema::create('location_closures', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->ulid('ulid')->unique();
            $table->tenantForeignId('location_id', 'locations')->nullable();   // NULL = every location
            $table->string('name', 100);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->auditColumns();

            $table->index(['organization_id', 'ends_on']);   // the closures still to come (Time off, BusinessClock)
        });

        // When each location's front desk is open, a span per weekday (none = closed that day). Working
        // time is counted in these hours, closures skipped (BusinessClock): how long a visit request
        // waits for an answer. Provider schedules are separate: when patients can be seen.
        Schema::create('location_hours', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('location_id', 'locations', 'cascade', index: false);   // covered by the unique below
            $table->smallInteger('day_of_week');                     // 0 = Sunday … 6 = Saturday
            $table->time('opens_at');
            $table->time('closes_at');
            $table->auditColumns();

            $table->unique(['location_id', 'day_of_week']);
        });

        // The clinic's own patient-flow steps for a visit: Arrived, In exam room, With provider, Checkout.
        Schema::create('visit_stages', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('location_id', 'locations', index: false)->nullable();   // NULL = every location
            $table->string('name', 50);
            $table->smallInteger('sort_order');
            $table->char('color', 7)->nullable();
            $table->boolean('is_waiting')->default(false);           // counts towards wait time
            $table->boolean('is_terminal')->default(false);
            $table->boolean('is_active')->default(true);
            $table->auditColumns();

            $table->unique(['organization_id', 'location_id', 'name'])->nullsNotDistinct();
        });

        Constraint::check('form_template_versions', 'valid_version', 'version >= 1');
        Constraint::check('form_template_versions', 'fields_are_a_list', "jsonb_typeof(fields) = 'array' AND jsonb_array_length(fields) > 0");
        Constraint::in('appointment_types', 'category', ['new_patient', 'follow_up', 'procedure', 'annual', 'same_day']);
        Constraint::in('appointment_types', 'allowed_visit_mode', ['in_person', 'telehealth', 'either']);
        Constraint::in('appointment_types', 'approval_policy', ['never', 'new_patients', 'always']);
        Constraint::in('appointment_types', 'audience', ['individual', 'couple', 'family']);
        // the online booking page books for one person (a couple or family is set up by the clinic first)
        Constraint::check('appointment_types', 'online_for_one', "audience = 'individual' OR NOT can_patient_book");
        Constraint::check('appointment_types', 'valid_color', "color IS NULL OR color ~ '^#[0-9A-Fa-f]{6}$'");
        Constraint::check('appointment_types', 'positive_duration', 'default_duration_minutes > 0');
        Constraint::check('appointment_types', 'valid_buffers', 'buffer_before_minutes >= 0 AND buffer_after_minutes >= 0');
        Constraint::check('appointment_types', 'valid_window', 'min_notice_minutes >= 0 AND max_days_ahead > 0');
        Constraint::check('appointment_type_provider', 'positive_duration', 'duration_minutes IS NULL OR duration_minutes > 0');
        Constraint::in('visit_reasons', 'urgency', ['routine', 'soon', 'same_day']);
        Constraint::check('schedule_templates', 'dates_in_order', 'ends_on IS NULL OR ends_on >= starts_on');
        Constraint::check('schedule_templates', 'valid_repeat', 'repeat_every_weeks >= 1');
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
        Constraint::in('scheduling_rules', 'rule_type', ['max_per_period', 'only_between', 'not_after', 'min_gap']);
        Constraint::in('scheduling_rules', 'per_period', ['session', 'day', 'week']);
        Constraint::check('provider_absences', 'times_in_order', 'ends_at > starts_at');
        Constraint::check('location_closures', 'dates_in_order', 'ends_on >= starts_on');
        Constraint::check('location_hours', 'valid_day', 'day_of_week BETWEEN 0 AND 6');
        Constraint::check('location_hours', 'times_in_order', 'opens_at < closes_at');
        Constraint::check('visit_stages', 'valid_sort_order', 'sort_order >= 0');
        Constraint::check('visit_stages', 'valid_color', "color IS NULL OR color ~ '^#[0-9A-Fa-f]{6}$'");
    }

    public function down(): void
    {
        Schema::dropIfExists('visit_stages');
        Schema::dropIfExists('location_hours');
        Schema::dropIfExists('location_closures');
        Schema::dropIfExists('provider_absences');
        Schema::dropIfExists('scheduling_rules');
        Schema::dropIfExists('schedule_template_blocks');
        Schema::dropIfExists('schedule_templates');
        Schema::dropIfExists('visit_reasons');
        Schema::dropIfExists('appointment_type_provider');
        Schema::dropIfExists('appointment_types');
        Schema::dropIfExists('form_template_versions');
        Schema::dropIfExists('form_templates');
    }
};
