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
        Schema::create('patient_payments', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->ulid('ulid')->unique();
            $table->tenantForeignId('patient_id', 'patients');
            $table->tenantForeignId('appointment_id', 'appointments')->nullable()->comment('the session it pays for');
            $table->tenantForeignId('payment_customer_id', 'payment_customers');
            $table->integer('amount_cents')->comment('US dollars');
            $table->string('status', 20)->comment('PatientPaymentStatus');
            $table->string('external_payment_id', 255)->nullable()->comment('pi_…');
            $table->string('failure_reason', 300)->nullable();
            $table->string('card_brand', 20)->nullable()->comment('the card it was charged on, as it was');
            $table->char('card_last4', 4)->nullable();
            // created_by: who charged it
            $table->auditColumns();

            $table->index(['organization_id', 'patient_id', 'created_at']);
            $table->index(['organization_id', 'created_at']);

            $table->comment('A charge to a patient\'s card for a visit, and how it went.');
        });
        Constraint::check('patient_payments', 'positive_amount', 'amount_cents > 0');
        Constraint::in('patient_payments', 'status', ['succeeded', 'processing', 'failed', 'needs_client']);
        Constraint::check('patient_payments', 'failed_has_reason', "status NOT IN ('failed', 'needs_client') OR failure_reason IS NOT NULL");

        RowLevelSecurity::enable('patient_payments');
        Stamps::on('patient_payments');
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_payments');
    }
};
