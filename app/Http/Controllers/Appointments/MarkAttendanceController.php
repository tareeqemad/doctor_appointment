<?php

namespace App\Http\Controllers\Appointments;

use App\Enums\AppointmentStatus;
use App\Enums\Attendance;
use App\Http\Controllers\Controller;
use App\Http\Requests\Appointments\MarkAttendanceRequest;
use App\Models\Appointment;
use Illuminate\Http\RedirectResponse;

/**
 * A session held with a partner or family: who came. The session is held (completed) as a whole;
 * here one person is marked as having come or not, which is what their chart and Journey count.
 */
class MarkAttendanceController extends Controller
{
    public function __invoke(MarkAttendanceRequest $request, Appointment $appointment): RedirectResponse
    {
        abort_unless($appointment->patient_group_id !== null && $appointment->status === AppointmentStatus::Completed, 409, clinic_words('Only :a_visit held with others marks who came.'));
        $attendee = $appointment->attendees()->whereHas('patient', fn ($q) => $q->where('ulid', $request->validated('person')))->firstOrFail();
        $attendee->update(['attendance' => Attendance::from($request->validated('attendance'))]);

        return back()->with('success', "{$attendee->patient->full_name}: ".mb_strtolower($attendee->attendance->label()).'.');
    }
}
