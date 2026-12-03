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
        // Times texted to a patient instead of a callback (/t/{token}): one row per time; the one they
        // pick gets the visit it became. Re-checked when picked, so a taken time is never double-booked.
        Schema::create('slot_offers', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->tenant();
            $table->tenantForeignId('patient_access_token_id', 'patient_access_tokens', 'cascade');
            $table->tenantForeignId('task_id', 'tasks')->nullable();
            $table->tenantForeignId('appointment_type_id', 'appointment_types');
            $table->tenantForeignId('provider_id', 'providers');
            $table->tenantForeignId('location_id', 'locations');
            $table->string('visit_mode', 15)->comment('in_person | telehealth');
            $table->timestampTz('starts_at');
            $table->tenantForeignId('appointment_id', 'appointments')->nullable()->unique();
            $table->auditColumns();

            $table->comment('Times texted to a patient instead of a callback; the one they pick is booked.');
        });
        Constraint::in('slot_offers', 'visit_mode', ['in_person', 'telehealth']);

        RowLevelSecurity::enable('slot_offers');
        Stamps::on('slot_offers');
    }

    public function down(): void
    {
        Schema::dropIfExists('slot_offers');
    }
};
