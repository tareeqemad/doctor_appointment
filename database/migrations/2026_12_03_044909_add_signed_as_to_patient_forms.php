<?php

use App\Support\Database\Constraint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Who signed a form of a client under 18: the client, or their guardian for them (the typed name says who). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patient_forms', fn (Blueprint $table) => $table->string('signed_as', 10)->nullable());
        Constraint::in('patient_forms', 'signed_as', ['client', 'guardian']);
        Constraint::check('patient_forms', 'signed_as_when_signed', 'signed_as IS NULL OR signed_name IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE patient_forms DROP CONSTRAINT IF EXISTS patient_forms_signed_as_enum');
        DB::statement('ALTER TABLE patient_forms DROP CONSTRAINT IF EXISTS patient_forms_signed_as_when_signed');
        Schema::table('patient_forms', fn (Blueprint $table) => $table->dropColumn('signed_as'));
    }
};
