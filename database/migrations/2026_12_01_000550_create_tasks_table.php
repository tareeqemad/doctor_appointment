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
        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->ulid('ulid')->unique();
            $table->string('task_type', 30)->comment('agent_handoff | booking_approval | callback | waitlist_offer | follow_up_outreach | import_review | portal_intake | coming_of_age | measure_alert …');
            // covered by the queue index below
            $table->tenantForeignId('work_queue_id', 'work_queues', index: false)->nullable();
            $table->foreignId('assigned_to_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->tenantForeignId('patient_id', 'patients')->nullable();
            $table->tenantForeignId('appointment_id', 'appointments')->nullable();
            $table->string('subject_type', 50)->nullable()->comment('polymorphic: organization checked in the Action');
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('title', 200);
            $table->string('status', 15)->comment('open | claimed | waiting | done | cancelled');
            $table->string('priority', 10)->default('normal')->comment('stat | high | normal | low');
            $table->timestampTz('due_at')->nullable();
            $table->timestampTz('escalated_at')->nullable()->comment('raised as its due time came close (a visit request: EscalateRequests), once');
            $table->timestampTz('escalation_texted_at')->nullable()->comment('the clinic\'s alert number was told (within texting hours: may come later than escalated_at)');
            $table->foreignId('claimed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('claimed_at')->nullable();
            $table->foreignId('completed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('completed_at')->nullable();
            $table->string('resolution', 255)->nullable();
            $table->text('callback_phone')->nullable()->comment('encrypted, E.164: who to call back (a caller may not be a patient yet)');
            $table->char('callback_phone_hash', 64)->nullable()->comment('blind index: the same caller\'s tasks are merged into one');
            $table->string('created_by_type', 15)->comment('staff | agent | system');
            $table->auditColumns();

            $table->index(['organization_id', 'work_queue_id', 'status', 'due_at']);
            $table->index(['organization_id', 'assigned_to_user_id', 'status']);
            $table->index(['subject_type', 'subject_id']);
            $table->index(['organization_id', 'callback_phone_hash']);

            $table->comment('One table for every piece of human work: call-backs, approvals, follow-ups. In a queue or with one person.');
        });
        // The inbox: open work by urgency, then due time.
        DB::statement("CREATE INDEX tasks_open_by_priority ON tasks (organization_id, priority, due_at) WHERE status IN ('open', 'claimed', 'waiting')");
        // A visit request is a booking_approval task: one open at a time per visit, and the deadline
        // sweeper (appointments:answer-overdue-requests) finds the overdue ones by due time.
        DB::statement("CREATE UNIQUE INDEX tasks_one_open_approval ON tasks (appointment_id) WHERE task_type = 'booking_approval' AND status IN ('open', 'claimed', 'waiting')");
        // A client has one open follow-up at a time (ReachOutToClient; a double click or the morning run can't add a second).
        DB::statement("CREATE UNIQUE INDEX tasks_one_open_follow_up ON tasks (patient_id) WHERE task_type = 'follow_up_outreach' AND status IN ('open', 'claimed', 'waiting')");
        DB::statement("CREATE INDEX tasks_open_approvals ON tasks (organization_id, due_at) WHERE task_type = 'booking_approval' AND status IN ('open', 'claimed', 'waiting')");
        // Approvals → "Approved by rules": decided approvals, the latest first.
        DB::statement("CREATE INDEX tasks_decided_approvals ON tasks (organization_id, completed_at) WHERE task_type = 'booking_approval' AND status = 'done'");
        Constraint::in('tasks', 'task_type', ['agent_handoff', 'booking_approval', 'callback', 'waitlist_offer', 'follow_up_outreach', 'import_review', 'portal_intake', 'coming_of_age', 'measure_alert']);
        Constraint::in('tasks', 'status', ['open', 'claimed', 'waiting', 'done', 'cancelled']);
        Constraint::in('tasks', 'priority', ['stat', 'high', 'normal', 'low']);
        Constraint::in('tasks', 'created_by_type', ['staff', 'agent', 'patient_link', 'system']);
        Constraint::check('tasks', 'staff_task_has_user', "created_by_type <> 'staff' OR created_by_user_id IS NOT NULL");
        Schema::table('tasks', function (Blueprint $table) {
            $table->foreign(['organization_id', 'appointment_id', 'patient_id'], 'tasks_appointment_id_agrees')
                ->references(['organization_id', 'id', 'patient_id'])->on('appointments')->restrictOnDelete()
                ->deferrable()->initiallyImmediate();   // a merge (MergePatients) moves both, checked at commit
        });
        Constraint::check('tasks', 'appointment_names_patient', 'appointment_id IS NULL OR patient_id IS NOT NULL');
        Constraint::check('tasks', 'has_owner', 'work_queue_id IS NOT NULL OR assigned_to_user_id IS NOT NULL');
        Constraint::check('tasks', 'claimed_has_who_and_when', "status <> 'claimed' OR (claimed_by_user_id IS NOT NULL AND claimed_at IS NOT NULL)");
        Constraint::check('tasks', 'done_has_time', "status <> 'done' OR completed_at IS NOT NULL");

        RowLevelSecurity::enable('tasks');
        Stamps::on('tasks');
    }

    public function down(): void
    {
        Schema::dropIfExists('tasks');
    }
};
