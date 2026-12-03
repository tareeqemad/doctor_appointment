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
        Schema::create('patient_contacts', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('patient_id', 'patients');
            $table->text('full_name')->comment('encrypted');
            $table->string('relationship', 30);
            $table->text('phone')->nullable()->comment('encrypted');
            $table->boolean('is_emergency_contact')->default(false);
            $table->boolean('is_guardian')->default(false);
            $table->boolean('is_guarantor')->default(false);
            // a guardian (is_guardian) gets the clinic's texts and emails about the client, each once they agreed to it;
            // number and address have a blind index, so a reply from the guardian finds the client
            $table->text('email')->nullable()->comment('encrypted');
            $table->char('phone_hash', 64)->nullable();
            $table->char('email_hash', 64)->nullable();
            $table->timestampTz('texts_agreed_at')->nullable()->comment('NULL: no texts to them');
            $table->timestampTz('emails_agreed_at')->nullable()->comment('NULL: no emails to them');
            $table->auditColumns();

            $table->index(['organization_id', 'phone_hash']);

            $table->comment('People linked to a patient: emergency contacts, guardians of a minor, who may be told what.');
        });
        Constraint::check('patient_contacts', 'texts_need_a_phone', 'texts_agreed_at IS NULL OR phone IS NOT NULL');
        Constraint::check('patient_contacts', 'emails_need_an_address', 'emails_agreed_at IS NULL OR email IS NOT NULL');

        RowLevelSecurity::enable('patient_contacts');
        Stamps::on('patient_contacts');
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_contacts');
    }
};
