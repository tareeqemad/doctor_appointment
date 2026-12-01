<?php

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
            $table->string('prompt_key', 50);                        // booking_agent, note_draft
            $table->integer('version');
            $table->text('body');
            $table->boolean('is_active')->default(false);
            $table->auditColumns();

            $table->unique(['organization_id', 'prompt_key', 'version'])->nullsNotDistinct();
        });

        // Only one version of a prompt is live at a time.
        DB::statement('CREATE UNIQUE INDEX ai_prompts_one_active ON ai_prompts (organization_id, prompt_key) NULLS NOT DISTINCT WHERE is_active');

        // The AI agent is an API client with no clinical read scope.
        Schema::create('api_clients', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->tenant();
            $table->string('name', 100);
            $table->char('token_hash', 64)->unique();
            $table->jsonb('scopes');                                 // ["availability.read", "appointments.book"]
            $table->timestampTz('last_used_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->auditColumns();
        });

        // Same request twice → same answer, one booking.
        Schema::create('api_idempotency_keys', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('api_client_id', 'api_clients', 'cascade');
            $table->string('idempotency_key', 100);
            $table->char('request_hash', 64);
            $table->smallInteger('response_status')->nullable();
            $table->text('response_body')->nullable();               // encrypted JSON
            $table->timestampTz('expires_at')->index();
            $table->auditColumns();

            $table->unique(['api_client_id', 'idempotency_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_idempotency_keys');
        Schema::dropIfExists('api_clients');
        Schema::dropIfExists('ai_prompts');
    }
};
