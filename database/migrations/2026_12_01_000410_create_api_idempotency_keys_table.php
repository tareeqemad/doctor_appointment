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
        // Same request twice → same answer, one booking.
        Schema::create('api_idempotency_keys', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('api_client_id', 'api_clients', 'cascade');
            $table->string('idempotency_key', 100);
            $table->char('request_hash', 64);
            $table->smallInteger('response_status')->nullable();
            $table->text('response_body')->nullable()->comment('encrypted JSON');
            $table->timestampTz('expires_at')->index();
            $table->auditColumns();

            $table->unique(['api_client_id', 'idempotency_key']);

            $table->comment('API requests already answered: the same request twice gets the same answer, one booking.');
        });

        RowLevelSecurity::enable('api_idempotency_keys');
        Stamps::on('api_idempotency_keys');
    }

    public function down(): void
    {
        Schema::dropIfExists('api_idempotency_keys');
    }
};
