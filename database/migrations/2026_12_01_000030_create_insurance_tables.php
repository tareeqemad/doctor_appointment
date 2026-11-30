<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payers', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('name', 150);
            $table->string('payer_code', 30)->nullable();            // clearinghouse payer id
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        // Which insurance each provider accepts: checked before a slot is offered.
        Schema::create('payer_provider', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('payer_id', 'payers', 'cascade');
            $table->tenantForeignId('provider_id', 'providers', 'cascade');
            $table->tenantForeignId('location_id', 'locations')->nullable();   // NULL = every location
            $table->boolean('is_in_network')->default(true);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->timestampsTz();

            $table->unique(['payer_id', 'provider_id', 'location_id'])->nullsNotDistinct();
        });

        Schema::create('insurance_policies', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('patient_id', 'patients');
            $table->tenantForeignId('payer_id', 'payers');
            $table->string('priority', 10);                          // primary | secondary | tertiary
            $table->text('member_id');                               // encrypted
            $table->string('group_number', 50)->nullable();
            $table->string('plan_name', 150)->nullable();
            $table->string('subscriber_relationship', 20)->default('self');
            $table->text('subscriber_name')->nullable();             // encrypted
            $table->text('subscriber_date_of_birth')->nullable();    // encrypted
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->tenantForeignId('card_front_document_id', 'patient_documents')->nullable();
            $table->tenantForeignId('card_back_document_id', 'patient_documents')->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('insurance_policies');
        Schema::dropIfExists('payer_provider');
        Schema::dropIfExists('payers');
    }
};
