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
        Schema::create('patient_documents', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->ulid('ulid')->unique();
            $table->tenantForeignId('patient_id', 'patients');
            $table->string('category', 30)->comment('legacy_record | insurance_card | photo_id | consent_form | lab_result | referral_letter');
            $table->string('source', 20)->comment('staff | patient_upload | import | generated');
            $table->text('file_path');
            $table->string('mime_type', 100);
            $table->bigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->boolean('is_patient_visible')->default(false);
            $table->timestampTz('released_at')->nullable();
            $table->string('sensitivity_category', 30)->nullable();
            $table->auditColumns();
            $table->softDeletesTz();

            $table->comment('Files in a patient\'s chart (scans, uploads); the files live in encrypted storage.');
        });
        Constraint::in('patient_documents', 'category', ['legacy_record', 'insurance_card', 'photo_id', 'consent_form', 'lab_result', 'referral_letter']);
        Constraint::in('patient_documents', 'source', ['staff', 'patient_upload', 'import', 'generated']);

        RowLevelSecurity::enable('patient_documents');
        Stamps::on('patient_documents');
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_documents');
    }
};
