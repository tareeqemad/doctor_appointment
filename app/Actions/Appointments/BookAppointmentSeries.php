<?php

namespace App\Actions\Appointments;

use App\Enums\Actor;
use App\Enums\MessageKind;
use App\Enums\VisitMode;
use App\Models\Appointment;
use App\Models\AppointmentSeries;
use App\Models\AppointmentType;
use App\Models\Location;
use App\Models\Patient;
use App\Models\PatientGroup;
use App\Models\Provider;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Books recurring visits: the first time as chosen, then the same local time every n weeks (8:00 stays
 * 8:00 across a daylight-saving change). A later date that isn't free is skipped and reported, so
 * the front desk can place it by hand; the first one must be free.
 */
class BookAppointmentSeries
{
    public function __construct(private BookAppointment $bookAppointment, private MessageAboutAppointment $messageAbout) {}

    /**
     * @return array{series: AppointmentSeries, booked: Collection<int, Appointment>, skipped: list<CarbonImmutable>} skipped = local start times not booked
     *
     * @throws ValidationException when the first time is not free
     */
    public function handle(Patient $patient, AppointmentType $type, Provider $provider, Location $location, CarbonImmutable $firstStartsAt, Actor $bookedBy, VisitMode $visitMode, int $everyWeeks, int $visits, ?string $patientNote = null, ?PatientGroup $group = null): array
    {
        return DB::transaction(function () use ($patient, $type, $provider, $location, $firstStartsAt, $bookedBy, $visitMode, $everyWeeks, $visits, $patientNote, $group) {
            $series = AppointmentSeries::create([
                'patient_id' => $patient->id,
                'provider_id' => $provider->id,
                'repeat_every_weeks' => $everyWeeks,
                'planned_visits' => $visits,
            ]);

            $localFirst = $firstStartsAt->setTimezone($location->timezone);
            $booked = collect();
            $skipped = [];

            for ($n = 0; $n < $visits; $n++) {
                $local = $localFirst->addWeeks($n * $everyWeeks);
                try {
                    $booked->push($this->bookAppointment->handle($patient, $type, $provider, $location, $local->utc(), $bookedBy, $visitMode, $patientNote, $series, group: $group));
                } catch (ValidationException $taken) {
                    if ($n === 0) {
                        throw $taken;
                    }
                    $skipped[] = $local;
                }
            }

            DB::afterCommit(fn () => $this->messageAbout->handle($booked->first(), MessageKind::Booked));

            return ['series' => $series, 'booked' => $booked, 'skipped' => $skipped];
        });
    }
}
