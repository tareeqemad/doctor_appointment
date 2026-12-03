<?php

use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Notes people add to a task. Its other changes are in the audit log.
        Schema::create('task_comments', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('task_id', 'tasks', 'cascade');
            $table->text('body')->comment('encrypted');
            $table->auditColumns();

            $table->comment('Notes people add to a task.');
        });

        RowLevelSecurity::enable('task_comments');
        Stamps::on('task_comments');
    }

    public function down(): void
    {
        Schema::dropIfExists('task_comments');
    }
};
