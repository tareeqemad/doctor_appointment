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
        Schema::create('user_work_queue', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->tenantForeignId('work_queue_id', 'work_queues', 'cascade');
            $table->boolean('can_claim')->default(true);
            $table->boolean('is_following')->default(false);
            $table->auditColumns();

            $table->unique(['user_id', 'work_queue_id']);

            $table->comment('Which staff work which queue.');
        });

        RowLevelSecurity::enable('user_work_queue');
        Stamps::on('user_work_queue');
    }

    public function down(): void
    {
        Schema::dropIfExists('user_work_queue');
    }
};
