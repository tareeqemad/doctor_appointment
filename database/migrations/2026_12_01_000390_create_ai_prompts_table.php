<?php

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
        // organization_id NULL = product default prompt.
        Schema::create('ai_prompts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('prompt_key', 50)->comment('booking_agent, note_draft');
            $table->integer('version');
            $table->text('body');
            $table->boolean('is_active')->default(false);
            $table->auditColumns();

            $table->unique(['organization_id', 'prompt_key', 'version'])->nullsNotDistinct();

            $table->comment('Instructions the AI agent works from, in versions; shared defaults and a clinic\'s own.');
        });

        // Only one version of a prompt is live at a time.
        DB::statement('CREATE UNIQUE INDEX ai_prompts_one_active ON ai_prompts (organization_id, prompt_key) NULLS NOT DISTINCT WHERE is_active');

        RowLevelSecurity::enable('ai_prompts', allowsSharedRows: true);   // organization_id NULL: a row every clinic reads, none writes
        Stamps::on('ai_prompts');
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_prompts');
    }
};
