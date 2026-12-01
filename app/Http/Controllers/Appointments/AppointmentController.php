<?php

namespace App\Http\Controllers\Appointments;

use App\Actions\Appointments\BookAppointment;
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
    public function store(StoreAppointmentRequest $request, BookAppointment $bookAppointment): RedirectResponse
    {
        $location = Location::firstWhere('ulid', $request->input('location'));

        $appointment = $bookAppointment->handle(
            Patient::firstWhere('ulid', $request->input('patient')),
            AppointmentType::firstWhere('code', $request->input('type')),
            Provider::firstWhere('ulid', $request->input('provider')),
            $location,
            CarbonImmutable::parse($request->input('starts_at'))->utc(),
            Actor::Staff,
            VisitMode::from($request->input('visit_mode')),
            $request->input('patient_note'),
        );

        return back()->with('success', 'Booked for '.$appointment->starts_at->setTimezone($location->timezone)->format('D, M j \a\t g:i A').'.');
    }
}
