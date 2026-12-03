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
        // The AI agent is an API client with no clinical read scope.
        Schema::create('api_clients', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->tenant();
            $table->string('name', 100);
            $table->char('token_hash', 64)->unique();
            $table->jsonb('scopes')->comment('["availability.read", "appointments.book"]');
            $table->timestampTz('last_used_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->auditColumns();

            $table->comment('Systems that call the API, the AI agent among them, each with its token (hash only) and scopes.');
        });

        RowLevelSecurity::enable('api_clients');
        Stamps::on('api_clients');
    }

    public function down(): void
    {
        Schema::dropIfExists('api_clients');
    }
};
