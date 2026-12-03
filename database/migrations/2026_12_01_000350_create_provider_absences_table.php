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
        // A whole day off is stored as the clinic-time midnights converted to UTC by the app.
        Schema::create('provider_absences', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->ulid('ulid')->unique();
            $table->tenantForeignId('provider_id', 'providers', index: false);
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->string('reason', 150)->nullable();
            $table->auditColumns();

            $table->index(['organization_id', 'provider_id', 'starts_at']);

            $table->comment('Time a provider is away (vacation, conference).');
        });
        Constraint::check('provider_absences', 'times_in_order', 'ends_at > starts_at');

        RowLevelSecurity::enable('provider_absences');
        Stamps::on('provider_absences');
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_absences');
    }
};
