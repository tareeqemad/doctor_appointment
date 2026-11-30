<?php

use App\Support\Database\Constraint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every piece of human work is a task: agent handoffs, booking approvals, callbacks, outreach.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_queues', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('location_id', 'locations')->nullable();
            $table->foreignId('role_id')->nullable()->index()->constrained()->restrictOnDelete();   // default members
            $table->string('name', 100);                             // Front desk, Triage nurses, Referrals
            $table->integer('default_due_minutes')->nullable();
            $table->integer('escalate_after_minutes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->unique(['organization_id', 'name']);
        });

        Schema::create('user_work_queue', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->tenantForeignId('work_queue_id', 'work_queues', 'cascade');
            $table->boolean('can_claim')->default(true);
            $table->boolean('is_following')->default(false);
            $table->timestampsTz();

            $table->unique(['user_id', 'work_queue_id']);
        });

        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->ulid('ulid')->unique();
            $table->string('task_type', 30);                         // agent_handoff | booking_approval | callback | waitlist_offer | follow_up_outreach | import_review …
            $table->tenantForeignId('work_queue_id', 'work_queues', index: false)->nullable();   // covered by the queue index below
            $table->foreignId('assigned_to_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->tenantForeignId('patient_id', 'patients')->nullable();
            $table->tenantForeignId('appointment_id', 'appointments')->nullable();
            $table->string('subject_type', 50)->nullable();          // polymorphic: organization checked in the Action
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('title', 200);
            $table->string('status', 15);                            // open | claimed | waiting | done | cancelled
            $table->string('priority', 10)->default('normal');       // stat | high | normal | low
            $table->timestampTz('due_at')->nullable();
            $table->foreignId('claimed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('claimed_at')->nullable();
            $table->foreignId('completed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('completed_at')->nullable();
            $table->string('resolution', 255)->nullable();
            $table->string('created_by_type', 15);                   // staff | agent | system
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->index(['organization_id', 'work_queue_id', 'status', 'due_at']);
            $table->index(['organization_id', 'assigned_to_user_id', 'status']);
            $table->index(['subject_type', 'subject_id']);
        });

        Schema::create('task_events', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('task_id', 'tasks');
            $table->string('event_type', 20);                        // created | assigned | claimed | reassigned | commented | status_changed | escalated
            $table->string('from_value', 100)->nullable();
            $table->string('to_value', 100)->nullable();
            $table->text('comment')->nullable();                     // encrypted
            $table->foreignId('acted_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('occurred_at');
            $table->timestampsTz();
        });

        Constraint::sameOrganization('work_queues', 'role_id', 'roles');
        Constraint::in('tasks', 'task_type', ['agent_handoff', 'booking_approval', 'callback', 'waitlist_offer', 'follow_up_outreach', 'import_review']);
        Constraint::in('tasks', 'status', ['open', 'claimed', 'waiting', 'done', 'cancelled']);
        Constraint::in('tasks', 'priority', ['stat', 'high', 'normal', 'low']);
        Constraint::in('tasks', 'created_by_type', ['staff', 'agent', 'patient_link', 'system']);
        Constraint::check('tasks', 'staff_task_has_user', "created_by_type <> 'staff' OR created_by_user_id IS NOT NULL");
        Constraint::check('tasks', 'has_owner', 'work_queue_id IS NOT NULL OR assigned_to_user_id IS NOT NULL');
        Constraint::check('tasks', 'claimed_has_who_and_when', "status <> 'claimed' OR (claimed_by_user_id IS NOT NULL AND claimed_at IS NOT NULL)");
        Constraint::check('tasks', 'done_has_time', "status <> 'done' OR completed_at IS NOT NULL");
        Constraint::in('task_events', 'event_type', ['created', 'assigned', 'claimed', 'reassigned', 'commented', 'status_changed', 'escalated']);
    }

    public function down(): void
    {
        Schema::dropIfExists('task_events');
        Schema::dropIfExists('tasks');
        Schema::dropIfExists('user_work_queue');
        Schema::dropIfExists('work_queues');
    }
};
