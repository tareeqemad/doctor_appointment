<?php

namespace App\Actions\Appointments;

use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Enums\Channel;
use App\Enums\ConfirmationMethod;
use App\Enums\ReminderStatus;
use App\Enums\VisitMode;
use App\Models\Appointment;
use App\Models\AppointmentSeries;
use App\Models\AppointmentType;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Provider;
use App\Services\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Books a visit into a time AvailabilityService offers, for staff today and for Pulse and online
 * booking later. The time is checked again at the moment of booking, and the database's no-overlap
 * constraint settles a race between two people taking the same slot.
 *
 * Staff bookings are confirmed at once; Pulse's and online ones wait for staff approval when the type
 * asks for it.
 * A telehealth visit needs the provider licensed in the state the patient lives in (when both are
 * on file): across state lines it would be practising without a license.
 */
class BookAppointment
{
    public function __construct(private AvailabilityService $availability, private TextAboutAppointment $textAbout) {}

    /** @throws ValidationException when the time is no longer free */
    public function handle(Patient $patient, AppointmentType $type, Provider $provider, Location $location, CarbonImmutable $startsAt, Actor $bookedBy, VisitMode $visitMode, ?string $patientNote = null, ?AppointmentSeries $series = null): Appointment
    {
        $slot = $this->availability
            ->slots($type, $startsAt, $startsAt->addDay(), $bookedBy, collect([$provider]), $location)
            ->first(fn (array $slot) => $slot['starts_at']->equalTo($startsAt));

        if ($slot === null) {
            throw ValidationException::withMessages(['starts_at' => 'That time is no longer free. Pick another one.']);
        }

        if ($visitMode === VisitMode::Telehealth) {
            $this->ensureLicensedFor($provider, $patient);
        }

        $needsApproval = in_array($bookedBy, [Actor::Agent, Actor::PatientLink], true) && $type->is_staff_approval_required;
        $status = $needsApproval ? AppointmentStatus::Requested : AppointmentStatus::Confirmed;

        try {
            $appointment = DB::transaction(fn () => Appointment::create([
                'patient_id' => $patient->id,
                'provider_id' => $provider->id,
                'location_id' => $location->id,
                'appointment_type_id' => $type->id,
                'appointment_series_id' => $series?->id,
                'status' => $status,
                'visit_mode' => $visitMode,
                'starts_at' => $slot['starts_at'],
                'ends_at' => $slot['ends_at'],
                'buffer_before_minutes' => $type->buffer_before_minutes,
                'buffer_after_minutes' => $type->buffer_after_minutes,
                'concurrency_slot' => $slot['concurrency_slot'],
                'is_new_patient' => ! $patient->appointments()->where('status', AppointmentStatus::Completed)->exists(),
                'patient_note' => $patientNote,
                'booked_by_type' => $bookedBy,
                'confirmed_at' => $status === AppointmentStatus::Confirmed ? now() : null,
                'hold_expires_at' => $status === AppointmentStatus::Requested ? now()->addDay()->min($slot['starts_at']) : null,
                'confirmation_method' => $status === AppointmentStatus::Confirmed && $bookedBy === Actor::Staff ? ConfirmationMethod::Staff : null,
            ]));
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23P01') {
                throw ValidationException::withMessages(['starts_at' => 'Someone just booked that time. Pick another one.']);
            }

            throw $exception;
        }

        $this->scheduleReminder($appointment);

        // A series texts once, for its first visit (BookAppointmentSeries); texts leave after the commit.
        if ($series === null) {
            DB::afterCommit(fn () => $this->textAbout->handle($appointment, TextAboutAppointment::BOOKED));
        }

        return $appointment;
    }

    /** A text the clinic's reminder_hours before the visit, unless that moment has already passed. */
    private function scheduleReminder(Appointment $appointment): void
    {
        $hours = Organization::findOrFail($appointment->organization_id)->setting('reminder_hours');
        $at = $appointment->starts_at->copy()->subHours($hours);

        if ($hours > 0 && $at->isFuture()) {
            $appointment->reminders()->create(['channel' => Channel::Sms, 'scheduled_at' => $at, 'status' => ReminderStatus::Scheduled]);
        }
    }

    /** @throws ValidationException when the provider has licenses on file and none for the patient's home state */
    private function ensureLicensedFor(Provider $provider, Patient $patient): void
    {
        $states = $provider->licensedStates();
        $home = $patient->addresses()->whereNotNull('state')->orderByDesc('is_primary')->orderByRaw("address_type = 'home' DESC")->value('state');

        if ($states !== [] && $home !== null && ! in_array($home, $states, true)) {
            throw ValidationException::withMessages([
                'visit_mode' => "{$provider->first_name} {$provider->last_name} isn't licensed in {$home}, where the patient lives. Book in person, or with a provider licensed there.",
            ]);
        }
    }
}
