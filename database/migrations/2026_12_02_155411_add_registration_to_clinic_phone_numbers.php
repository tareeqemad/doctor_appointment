<?php

use App\Support\Database\Constraint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Whether a clinic number is registered for business texting (A2P 10DLC), as Twilio last said (NumberRegistration). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clinic_phone_numbers', fn (Blueprint $table) => $table->string('registration', 15)->nullable());
        Constraint::in('clinic_phone_numbers', 'registration', ['registered', 'pending', 'not_registered', 'failed', 'toll_free']);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE clinic_phone_numbers DROP CONSTRAINT IF EXISTS clinic_phone_numbers_registration_enum');
        Schema::table('clinic_phone_numbers', fn (Blueprint $table) => $table->dropColumn('registration'));
    }
};
