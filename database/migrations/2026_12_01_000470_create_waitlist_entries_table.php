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
        Schema::create('waitlist_entries', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('patient_id', 'patients');
            $table->tenantForeignId('appointment_type_id', 'appointment_types');
            $table->tenantForeignId('provider_id', 'providers')->nullable()->comment('NULL = any provider');
            $table->tenantForeignId('location_id', 'locations')->nullable();
            $table->date('earliest_on');
            $table->date('latest_on')->nullable();
            $table->jsonb('preferred_days')->nullable()->comment('[1,3,5]');
            $table->time('preferred_start_time')->nullable();
            $table->time('preferred_end_time')->nullable();
            $table->tenantForeignId('current_appointment_id', 'appointments')->nullable();
            $table->string('status', 15)->comment('waiting | offered | booked | removed');
            $table->auditColumns();

            $table->index(['organization_id', 'status', 'appointment_type_id']);

            $table->comment('Patients waiting for an earlier or a first time, with what suits them.');
        });
        Constraint::agrees('waitlist_entries', ['current_appointment_id', 'patient_id'], 'appointments', ['id', 'patient_id']);
        Constraint::in('waitlist_entries', 'status', ['waiting', 'offered', 'booked', 'removed']);
        Constraint::check('waitlist_entries', 'dates_in_order', 'latest_on IS NULL OR latest_on >= earliest_on');
        Constraint::check('waitlist_entries', 'times_in_order', 'preferred_end_time IS NULL OR preferred_start_time IS NULL OR preferred_end_time > preferred_start_time');

        RowLevelSecurity::enable('waitlist_entries');
        Stamps::on('waitlist_entries');
    }

    public function down(): void
    {
        Schema::dropIfExists('waitlist_entries');
    }
};
