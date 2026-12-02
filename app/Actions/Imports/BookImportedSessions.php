<?php

namespace App\Actions\Imports;

use App\Actions\Appointments\BookAppointment;
use App\Actions\Audit\RecordAuditEvent;
use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Enums\AuditAction;
use App\Enums\ImportRowStatus;
use App\Enums\ImportStatus;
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
 * The sessions a calendar import found, booked as they were in the old system: the same day, time and
 * length, confirmed, with the provider and place the import was given. Each is checked again first (the
 * calendar may have filled since), and the database refuses a time already taken. Reminders follow only
 * when the import says so (the old system may still be sending its own).
 */
class BookImportedSessions
{
    public function __construct(private BookAppointment $bookAppointment, private RecordAuditEvent $audit) {}

    public function handle(DataImport $import): int
    {
        $import->update(['status' => ImportStatus::Importing, 'started_at' => now()]);
        $sessions = new CalendarSessions($import);
        $settings = $import->settings;
        $booked = 0;

        $import->rows()->where('status', ImportRowStatus::Pending)->get()->each(function (DataImportRow $row) use ($sessions, $settings, &$booked) {
            $read = $sessions->read($row->raw_data);
            if ($read['status'] !== ImportRowStatus::Pending) {
                $row->update(['status' => $read['status'], 'error_message' => $read['why']]);

                return;
            }

            try {
                $session = DB::transaction(function () use ($row, $read, $settings) {
                    $type = AppointmentType::findOrFail($read['appointment_type_id']);
                    $session = Appointment::create([
                        'patient_id' => $read['patient_id'],
                        'provider_id' => $settings['provider_id'],
                        'location_id' => $settings['location_id'],
                        'appointment_type_id' => $type->id,
                        'status' => AppointmentStatus::Confirmed,
                        'visit_mode' => VisitMode::from($settings['visit_mode']),
                        'starts_at' => CarbonImmutable::parse($row->raw_data['starts_at']),
                        'ends_at' => CarbonImmutable::parse($row->raw_data['ends_at']),
                        'booked_by_type' => Actor::System,
                        'confirmed_at' => now(),
                        'idempotency_key' => CalendarSessions::key($row->raw_data),
                    ]);
                    if ($settings['remind']) {
                        $this->bookAppointment->scheduleReminder($session->load('location'));
                    }

                    return $session;
                });
            } catch (QueryException $refused) {
                $row->update(['status' => ImportRowStatus::Failed, 'error_message' => match ($refused->getCode()) {
                    '23P01' => 'Something else is booked then',
                    '23505' => 'Already imported',
                    default => throw $refused,
                }]);

                return;
            }

            $row->update(['status' => ImportRowStatus::Imported, 'record_type' => 'appointment', 'record_id' => $session->id]);
            $booked++;
        });

        $import->update(['status' => ImportStatus::Done, 'finished_at' => now()]);
        $this->audit->handle(AuditAction::Create, $import, changes: ['sessions' => $booked]);

        return $booked;
    }
}
