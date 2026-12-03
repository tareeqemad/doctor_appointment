<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A message about a client under 18 that went to their guardian (sent), or came from them (a reply):
 * patient_id stays the client's, patient_contact_id names the guardian. A guardian taken off the
 * chart later leaves their messages in the client's file, no longer naming them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patient_messages', function (Blueprint $table) {
            $table->unsignedBigInteger('patient_contact_id')->nullable();
            $table->index(['organization_id', 'patient_contact_id']);
        });
        // their organization stays (the row is still the clinic's): only the guardian goes (PostgreSQL 15+)
        DB::statement('ALTER TABLE patient_messages ADD CONSTRAINT patient_messages_patient_contact_id_foreign FOREIGN KEY (organization_id, patient_contact_id) REFERENCES patient_contacts (organization_id, id) ON DELETE SET NULL (patient_contact_id)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE patient_messages DROP CONSTRAINT IF EXISTS patient_messages_patient_contact_id_foreign');
        Schema::table('patient_messages', function (Blueprint $table) {
            $table->dropIndex(['organization_id', 'patient_contact_id']);
            $table->dropColumn('patient_contact_id');
        });
    }
};
