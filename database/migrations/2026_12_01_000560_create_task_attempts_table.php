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
        // Each try at reaching the person: when (created_at), who (created_by_user_id) and how it went.
        // Two tries without an answer and the task waits; three and it closes (RecordCallbackOutcome).
        Schema::create('task_attempts', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('task_id', 'tasks', 'cascade');
            $table->string('outcome', 20)->comment('booked | resolved | no_answer | left_voicemail');
            $table->string('note', 255)->nullable();
            $table->auditColumns();

            $table->comment('Each try at reaching the person a task is about, and how it went.');
        });

        Constraint::in('task_attempts', 'outcome', ['booked', 'resolved', 'no_answer', 'left_voicemail']);

        RowLevelSecurity::enable('task_attempts');
        Stamps::on('task_attempts');
    }

    public function down(): void
    {
        Schema::dropIfExists('task_attempts');
    }
};
