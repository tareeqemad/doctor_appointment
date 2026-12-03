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
        Schema::create('appointment_types', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('name', 100);
            $table->string('code', 20);
            $table->string('category', 20)->comment('new_patient | follow_up | procedure | annual | same_day');
            $table->string('audience', 10)->default('individual')->comment('TypeAudience: individual | couple | family (who its sessions are for)');
            $table->smallInteger('default_duration_minutes');
            $table->smallInteger('buffer_before_minutes')->default(0);
            $table->smallInteger('buffer_after_minutes')->default(0);
            $table->string('allowed_visit_mode', 15)->default('in_person')->comment('in_person | telehealth | either');
            $table->char('color', 7)->nullable();
            $table->integer('min_notice_minutes')->default(0);
            $table->smallInteger('max_days_ahead')->default(180);
            $table->smallInteger('recall_interval_days')->nullable();
            $table->boolean('is_referral_required')->default(false);
            $table->boolean('is_prior_auth_required')->default(false);
            $table->string('approval_policy', 15)->default('new_patients')->comment('ApprovalPolicy: which Pulse and online bookings wait for staff approval');
            $table->boolean('can_agent_book')->default(true);
            $table->boolean('can_patient_book')->default(false)->comment('offered on the clinic\'s online booking page');
            $table->boolean('is_active')->default(true);
            $table->auditColumns();

            $table->unique(['organization_id', 'code']);

            $table->comment('What can be booked (intake, follow-up, couples session...), with length and who it is for.');
        });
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

        RowLevelSecurity::enable('appointment_types');
        Stamps::on('appointment_types');
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_types');
    }
};
