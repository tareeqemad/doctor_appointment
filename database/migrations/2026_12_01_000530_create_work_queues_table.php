<?php

use App\Support\Database\Constraint;
use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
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
            $table->foreignId('role_id')->nullable()->index()->comment('default members')->constrained()->restrictOnDelete();
            $table->string('name', 100)->comment('Front desk, Triage nurses, Referrals');
            $table->integer('default_due_minutes')->nullable();
            $table->integer('escalate_after_minutes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->auditColumns();

            $table->unique(['organization_id', 'name']);

            $table->comment('A shared pool of tasks for a role or team.');
        });

        Constraint::sameOrganization('work_queues', 'role_id', 'roles');

        RowLevelSecurity::enable('work_queues');
        Stamps::on('work_queues');
    }

    public function down(): void
    {
        Schema::dropIfExists('work_queues');
    }
};
