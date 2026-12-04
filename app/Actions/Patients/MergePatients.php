<?php

namespace App\Actions\Patients;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Models\Patient;
use App\Support\Database\ClinicalPkg;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Two charts that are one person (a typo online, a new phone): the duplicate is merged into the chart
 * kept. Everything that's still in use moves to it (visits, tasks, phones, insurance, links...); the
 * history stays where it was written (messages, consents, the audit log: append-only) on the
 * duplicate, which is kept, marked merged into the other, and hidden from lists. Nothing is lost
 * and nothing in the history is rewritten.
 *
 * Every table with a patient_id is in one of the two lists below (MergePatientsTest fails when a new
 * one is in neither), so a table added later is never left pointing at a merged chart by accident.
 * Rows that must name the same patient as their visit are checked at commit (deferrable foreign
 * keys), once every row has moved.
 */
class MergePatients
{
    /** Moved to the chart kept. */
    public const MOVES = [
        'agent_conversations', 'appointment_attendees', 'appointment_series', 'appointments', 'patient_group_members', 'patient_payments', 'follow_up_requests', 'patient_forms', 'identity_verifications',
        'insurance_policies', 'patient_access_grants', 'patient_access_tokens', 'patient_addresses', 'patient_contacts', 'patient_documents', 'patient_emails',
        'patient_identifiers', 'patient_phones', 'payment_customers', 'tasks', 'verification_codes', 'waitlist_entries',
    ];

    /** Moved by the database with their visit (ON UPDATE CASCADE): a merge needs no right to read them. */
    public const FOLLOW_THEIR_VISIT = ['progress_notes'];

    /** Clinical records with no visit, moved by the database (ClinicalPkg::moveDiagnoses): unread, like the notes. */
    public const MOVED_BY_THE_DATABASE = ['patient_diagnoses'];

    /**
     * Left on the merged chart: history written about it (append-only), superbills issued for it (a document
     * already given out reads as issued), and the pairs people said were not duplicates.
     */
    public const STAYS = ['appointment_reminder_recipients', 'audit_logs', 'patient_consents', 'patient_messages', 'patient_duplicate_dismissals', 'superbills'];

    public function __construct(private RecordAuditEvent $recordAuditEvent) {}

    /** @throws ValidationException when the two can't be merged */
    public function handle(Patient $keep, Patient $duplicate): Patient
    {
        return DB::transaction(function () use ($keep, $duplicate) {
            [$keep, $duplicate] = [Patient::whereKey($keep->id)->lockForUpdate()->firstOrFail(), Patient::whereKey($duplicate->id)->lockForUpdate()->firstOrFail()];
            if ($keep->is($duplicate) || $keep->organization_id !== $duplicate->organization_id) {
                throw ValidationException::withMessages(['patient' => 'Pick two different charts of this clinic.']);
            }

            DB::statement('SET CONSTRAINTS ALL DEFERRED');   // visits and the rows that name their patient move together
            $this->resolveClashes($keep, $duplicate);

            $moved = collect(self::MOVES)->mapWithKeys(fn (string $table) => [$table => DB::table($table)
                ->where('organization_id', $keep->organization_id)
                ->where('patient_id', $duplicate->id)
                ->update(['patient_id' => $keep->id])])->filter()->all();
            $moved += array_filter(['patient_diagnoses' => ClinicalPkg::moveDiagnoses($duplicate->id, $keep->id)]);

            $duplicate->forceFill(['merged_into_patient_id' => $keep->id, 'merged_at' => now()])->save();
            $duplicate->delete();   // hidden from lists, kept for its history

            $this->recordAuditEvent->handle(AuditAction::Update, $keep, ['merged_in' => $duplicate->mrn, 'moved' => $moved]);

            return $keep;
        });
    }

    /**
     * What can exist once per chart: the same number twice goes, the duplicate's "primary" ones yield to the
     * kept chart's, and a couple or family names each person once.
     */
    private function resolveClashes(Patient $keep, Patient $duplicate): void
    {
        // one way into the portal per chart: the kept chart's stays, the duplicate's is turned off
        if (DB::table('patient_access_grants')->where('patient_id', $keep->id)->where('relationship', 'self')->where('status', '<>', 'revoked')->exists()) {
            DB::table('patient_access_grants')->where('patient_id', $duplicate->id)->where('status', '<>', 'revoked')
                ->update(['status' => 'revoked', 'revoked_at' => now()]);
        }

        DB::table('patient_phones')->where('patient_id', $duplicate->id)
            ->whereIn('number_hash', DB::table('patient_phones')->where('patient_id', $keep->id)->select('number_hash'))
            ->delete();

        // both in the same session (two charts of one person in a couple's session): it counts them once
        DB::table('appointment_attendees')->where('patient_id', $duplicate->id)
            ->whereIn('appointment_id', DB::table('appointment_attendees')->where('patient_id', $keep->id)->select('appointment_id'))
            ->delete();
        // both in the same couple or family: it keeps one of them (their sessions move to the kept chart)
        DB::table('patient_group_members')->where('patient_id', $duplicate->id)
            ->whereIn('patient_group_id', DB::table('patient_group_members')->where('patient_id', $keep->id)->select('patient_group_id'))
            ->delete();
        DB::table('patient_groups')->where('primary_patient_id', $duplicate->id)->update(['primary_patient_id' => $keep->id]);   // their sessions' contact follows (on update cascade)

        foreach (['patient_phones', 'patient_emails', 'patient_addresses'] as $table) {
            if (DB::table($table)->where('patient_id', $keep->id)->where('is_primary', true)->exists()) {
                DB::table($table)->where('patient_id', $duplicate->id)->update(['is_primary' => false]);
            }
        }
    }
}
