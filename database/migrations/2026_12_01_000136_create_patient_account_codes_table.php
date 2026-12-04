<?php

use App\Support\Database\Constraint;
use App\Support\Database\Stamps;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // "Email me a code": a client signs in to the portal without their password (also how they get in
        // when they forgot it). Only a hash is kept; a code works once, for a few minutes and a few tries.
        Schema::create('patient_account_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_account_id')->constrained('patient_accounts')->cascadeOnDelete();
            $table->char('code_hash', 64)->comment('SHA-256 of the 6-digit code, keyed with the app key');
            $table->timestampTz('expires_at');
            $table->smallInteger('attempts')->default(0)->comment('wrong codes typed against it');
            $table->timestampTz('used_at')->nullable();
            $table->auditColumns();

            // codes per account per hour (SendPortalCode), and the newest one to check
            $table->index(['patient_account_id', 'created_at']);

            $table->comment('One-time sign-in codes emailed to a client portal account (hash only).');
        });
        Constraint::check('patient_account_codes', 'valid_attempts', 'attempts >= 0');

        Stamps::on('patient_account_codes');
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_account_codes');
    }
};
