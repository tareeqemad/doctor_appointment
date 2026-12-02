<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Settings → Texting counts this month's texts from the clinic: read from this index, not the clinic's whole history. */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("CREATE INDEX patient_messages_outbound_texts ON patient_messages (organization_id, created_at) WHERE direction = 'outbound' AND channel = 'sms'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS patient_messages_outbound_texts');
    }
};
