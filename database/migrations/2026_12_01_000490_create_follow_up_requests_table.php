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
        // "Come back in 3 months" that is not booked yet (recall).
        Schema::create('follow_up_requests', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('patient_id', 'patients');
            $table->tenantForeignId('ordering_provider_id', 'providers')->nullable();
            $table->tenantForeignId('provider_id', 'providers')->nullable()->comment('NULL = anyone on the care team');
            $table->tenantForeignId('appointment_type_id', 'appointment_types');
            $table->tenantForeignId('visit_reason_id', 'visit_reasons')->nullable();
            $table->string('source', 20)->comment('checkout | protocol | manual | no_show | clinic_cancellation');
            $table->date('due_on');
            $table->date('window_starts_on');
            $table->date('window_ends_on');
            $table->string('urgency', 10)->default('routine')->comment('routine | soon | same_day');
            $table->string('status', 15)->comment('open | contacted | scheduled | completed | declined | expired | cancelled');
            $table->tenantForeignId('appointment_id', 'appointments')->nullable()->unique()->comment('the visit that fulfils it: the only link between the two');
            $table->string('closed_reason', 100)->nullable();
            $table->boolean('can_patient_self_schedule')->default(true);
            $table->boolean('is_offerable_by_agent')->default(true);
            $table->auditColumns();

            $table->index(['organization_id', 'status', 'due_on']);

            $table->comment('A visit a patient should come back for that is not booked yet (recall).');
        });
        Constraint::agrees('follow_up_requests', ['appointment_id', 'patient_id'], 'appointments', ['id', 'patient_id']);
        Constraint::agrees('follow_up_requests', ['visit_reason_id', 'appointment_type_id'], 'visit_reasons', ['id', 'appointment_type_id']);
        Constraint::in('follow_up_requests', 'source', ['checkout', 'protocol', 'manual', 'no_show', 'clinic_cancellation']);
        Constraint::in('follow_up_requests', 'urgency', ['routine', 'soon', 'same_day']);
        Constraint::in('follow_up_requests', 'status', ['open', 'contacted', 'scheduled', 'completed', 'declined', 'expired', 'cancelled']);
        Constraint::check('follow_up_requests', 'window_in_order', 'window_ends_on >= window_starts_on');
        Constraint::check('follow_up_requests', 'scheduled_has_appointment', "status NOT IN ('scheduled', 'completed') OR appointment_id IS NOT NULL");

        RowLevelSecurity::enable('follow_up_requests');
        Stamps::on('follow_up_requests');
    }

    public function down(): void
    {
        Schema::dropIfExists('follow_up_requests');
    }
};
