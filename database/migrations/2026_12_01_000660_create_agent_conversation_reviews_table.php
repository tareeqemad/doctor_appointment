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
        Schema::create('agent_conversation_reviews', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('agent_conversation_id', 'agent_conversations', 'cascade');
            $table->smallInteger('score')->comment('1..5');
            $table->string('issue_type', 30)->nullable();
            $table->text('notes')->nullable();
            $table->auditColumns();

            $table->comment('Quality reviews of sample agent conversations.');
        });
        Constraint::check('agent_conversation_reviews', 'valid_score', 'score BETWEEN 1 AND 5');

        RowLevelSecurity::enable('agent_conversation_reviews');
        Stamps::on('agent_conversation_reviews');
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_conversation_reviews');
    }
};
