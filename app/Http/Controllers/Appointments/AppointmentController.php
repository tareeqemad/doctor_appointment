<?php

namespace App\Http\Controllers\Appointments;

use App\Actions\Appointments\BookAppointment;
use App\Actions\Appointments\BookAppointmentSeries;
use App\Enums\Actor;
use App\Enums\VisitMode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Appointments\StoreAppointmentRequest;
use App\Models\AppointmentType;
use App\Models\Location;
use App\Models\Patient;
use App\Models\Provider;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;

/** Booking from the calendar (staff). */
class AppointmentController extends Controller
{
    /** One visit, or recurring visits when repeat_every_weeks is given. */
    public function store(StoreAppointmentRequest $request, BookAppointment $bookAppointment, BookAppointmentSeries $bookSeries): RedirectResponse
    {
        $location = Location::firstWhere('ulid', $request->input('location'));
        $group = $request->group();
        $visit = [
            // a session together is booked with the group's main contact (texted and billed for it)
            $group?->primaryPatient ?? Patient::firstWhere('ulid', $request->input('patient')),
            AppointmentType::firstWhere('code', $request->input('type')),
            Provider::firstWhere('ulid', $request->input('provider')),
            $location,
            CarbonImmutable::parse($request->input('starts_at'))->utc(),
            Actor::Staff,
            VisitMode::from($request->input('visit_mode')),
        ];

        if (! $request->filled('repeat_every_weeks')) {
            $appointment = $bookAppointment->handle(...$visit, patientNote: $request->input('patient_note'), group: $group);

            return back()->with('success', 'Booked for '.$appointment->localStart()->format('D, M j \a\t g:i A').'.');
        }

        $result = $bookSeries->handle(...$visit, everyWeeks: $request->integer('repeat_every_weeks'), visits: $request->integer('visits'), patientNote: $request->input('patient_note'), group: $group);
        $booked = "Booked {$result['booked']->count()} of {$request->integer('visits')} visits.";

        return $result['skipped']
            ? back()->with('warning', "{$booked} Not free: ".collect($result['skipped'])->map(fn (CarbonImmutable $day) => $day->format('M j'))->implode(', ').'. Place those by hand.')
            : back()->with('success', $booked);
    }
}
