<?php

use App\Support\Database\Constraint;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Progress notes: one per visit, written by its provider in a format (SOAP, DAP, BIRP, narrative),
 * a draft until signed. A signed note never changes (a trigger refuses it, whoever asks); what comes
 * later is an addendum, dated and signed by whoever wrote it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('progress_notes', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->ulid('ulid')->unique();
            $table->tenantForeignId('appointment_id', 'appointments', index: false);   // the unique index below covers it
            $table->tenantForeignId('patient_id', 'patients');
            $table->tenantForeignId('provider_id', 'providers');
            $table->string('format', 15);                            // NoteFormat: soap | dap | birp | narrative
            $table->text('content');                                 // encrypted JSON: section => text
            $table->boolean('ai_drafted')->default(false);           // started from a model's draft of the provider's own summary (DraftNote), then reviewed
            $table->timestampTz('signed_at')->nullable();
            $table->foreignId('signed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->auditColumns();

            $table->unique(['organization_id', 'appointment_id']);   // one note per visit
            $table->index(['organization_id', 'patient_id', 'signed_at']);
        });

        Schema::create('progress_note_addenda', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantForeignId('progress_note_id', 'progress_notes');
            $table->text('body');                                    // encrypted
            $table->auditColumns();                                  // who added it, and when
        });

        // The note is about its visit's patient (and moves with the visit when charts are merged).
        Schema::table('progress_notes', function (Blueprint $table) {
            $table->foreign(['organization_id', 'appointment_id', 'patient_id'], 'progress_notes_visit_agrees')
                ->references(['organization_id', 'id', 'patient_id'])->on('appointments')->restrictOnDelete()
                ->deferrable()->initiallyImmediate();
        });
        Constraint::in('progress_notes', 'format', ['soap', 'dap', 'birp', 'narrative']);
        Constraint::check('progress_notes', 'signed_by_someone', '(signed_at IS NULL) = (signed_by_user_id IS NULL)');

        // Signed is final: no change and no delete, for anyone (an addendum says what came later).
        // A merge of charts may still move it to the chart kept: only patient_id may change then.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION progress_note_signed_is_final() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF OLD.signed_at IS NOT NULL THEN
                    IF TG_OP = 'DELETE' THEN
                        RAISE EXCEPTION 'A signed progress note cannot be deleted';
                    END IF;
                    IF (to_jsonb(NEW) - 'patient_id' - 'updated_at' - 'updated_by_user_id') <> (to_jsonb(OLD) - 'patient_id' - 'updated_at' - 'updated_by_user_id') THEN
                        RAISE EXCEPTION 'A signed progress note cannot be changed: add an addendum';
                    END IF;
                END IF;
                RETURN CASE WHEN TG_OP = 'DELETE' THEN OLD ELSE NEW END;
            END $$
            SQL);
        DB::statement('REVOKE TRUNCATE ON progress_notes FROM '.RowLevelSecurity::RUNTIME_ROLE);   // the trigger doesn't see a TRUNCATE
        DB::statement('CREATE TRIGGER progress_notes_signed_is_final BEFORE UPDATE OR DELETE ON progress_notes FOR EACH ROW EXECUTE FUNCTION progress_note_signed_is_final()');
    }

    public function down(): void
    {
        Schema::dropIfExists('progress_note_addenda');
        Schema::dropIfExists('progress_notes');
        DB::statement('DROP FUNCTION IF EXISTS progress_note_signed_is_final()');
    }
};
