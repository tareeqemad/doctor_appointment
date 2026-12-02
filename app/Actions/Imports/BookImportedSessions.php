<?php

namespace App\Actions\Imports;

use App\Actions\Appointments\BookAppointment;
use App\Actions\Appointments\ChangeAppointmentStatus;
use App\Actions\Audit\RecordAuditEvent;
use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Enums\AuditAction;
use App\Enums\CancellationParty;
use App\Enums\ImportRowStatus;
use App\Enums\ImportStatus;
use App\Enums\ReminderStatus;
use App\Enums\VisitMode;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\DataImport;
use App\Models\DataImportRow;
use App\Support\Imports\CalendarSessions;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Does what a calendar import's check decided, for each session still ready, after deciding it once more
 * (the calendar here may have filled since): books a new session as it was in the old calendar (the same
 * day, time and length, confirmed), moves one an earlier import booked to where the old calendar has it
 * now, or cancels one cancelled there. The database refuses a time already taken and a session twice.
 * Each session is its own transaction: a stop halfway keeps what was done, and running it again goes on.
 * Reminders follow only when the import says so (the old system may still be sending its own).
 *
 * A booking here isn't a new booking (BookAppointment): these are existing clients' sessions coming over, so
 * no intake forms go out and nothing counts them as new clients; old system's sessions, as they were.
 */
class BookImportedSessions
{
    public function __construct(private BookAppointment $bookAppointment, private ChangeAppointmentStatus $changeStatus, private RecordAuditEvent $audit) {}

    public function handle(DataImport $import): int
    {
        $sessions = new CalendarSessions($import);
        $done = 0;
        $handled = 0;
        $import->progress(0);

        $import->rows()->reorder()->where('status', ImportRowStatus::Pending)->chunkById(100, function ($rows) use ($sessions, $import, &$done, &$handled) {
            foreach ($rows as $row) {
                $done += (int) $this->bring($row, $sessions, $import);
            }
            $import->progress($handled += $rows->count());
        });

        $import->update(['status' => ImportStatus::Done, 'finished_at' => now()]);
        $this->audit->handle(AuditAction::Update, $import, changes: ['sessions' => $done]);   // each session is in the audit trail too (Appointment records its own)

        return $done;
    }

    /** One session, decided once more and done: true when it came over (booked, moved or cancelled here). */
    private function bring(DataImportRow $row, CalendarSessions $sessions, DataImport $import): bool
    {
        $read = $sessions->read($row->raw_data);
        $checked = [...$row->raw_data, 'checked' => collect($read)->except('status', 'why')->all()];
        if ($read['status'] !== ImportRowStatus::Pending) {
            $row->update(['status' => $read['status'], 'error_message' => $read['why'], 'raw_data' => $checked]);

            return false;
        }

        try {
            $session = DB::transaction(fn () => match ($read['action']) {
                'book' => $this->book($row->raw_data, $read, $import->settings),
                'move' => $this->move(Appointment::lockForUpdate()->findOrFail($read['appointment_id']), $row->raw_data, $import->settings),
                'cancel' => $this->changeStatus->handle(Appointment::lockForUpdate()->findOrFail($read['appointment_id']), AppointmentStatus::Cancelled, cancelledBy: CancellationParty::Clinic),
            });
        } catch (QueryException $refused) {
            $row->update(['status' => ImportRowStatus::Failed, 'raw_data' => $checked, 'error_message' => match ($refused->getCode()) {
                '23P01' => 'Something else is booked then',
                '23505' => 'Already booked',
                default => throw $refused,
            }]);

            return false;
        }

        $row->update(['status' => ImportRowStatus::Imported, 'error_message' => null, 'raw_data' => $checked, 'record_type' => 'appointment', 'record_id' => $session->id]);

        return true;
    }

    private function book(array $entry, array $read, array $settings): Appointment
    {
        $type = AppointmentType::findOrFail($read['appointment_type_id']);
        $session = Appointment::create([
            'patient_id' => $read['patient_id'],
            'provider_id' => $settings['provider_id'],
            'location_id' => $settings['location_id'],
            'appointment_type_id' => $type->id,
            'status' => AppointmentStatus::Confirmed,
            'visit_mode' => VisitMode::from($read['visit_mode']),   // the type's own way, or the one chosen for a type that can be either
            'starts_at' => CarbonImmutable::parse($entry['starts_at']),
            'ends_at' => CarbonImmutable::parse($entry['ends_at']),
            'buffer_before_minutes' => $type->buffer_before_minutes,
            'buffer_after_minutes' => $type->buffer_after_minutes,
            'booked_by_type' => Actor::System,
            'confirmed_at' => now(),
            'idempotency_key' => CalendarSessions::key($entry['key']),
        ]);
        if ($settings['remind']) {
            $this->bookAppointment->scheduleReminder($session->load('location'));
        }

        return $session;
    }

    /** Where the old calendar has it now; its reminder follows (when it had one, or the import sends them). */
    private function move(Appointment $session, array $entry, array $settings): Appointment
    {
        $hadReminder = $session->reminders()->where('status', ReminderStatus::Scheduled)->exists();
        $session->update(['starts_at' => CarbonImmutable::parse($entry['starts_at']), 'ends_at' => CarbonImmutable::parse($entry['ends_at'])]);
        $session->reminders()->where('status', ReminderStatus::Scheduled)->delete();
        if ($hadReminder || $settings['remind']) {
            $this->bookAppointment->scheduleReminder($session->load('location'));
        }

        return $session;
    }
}
