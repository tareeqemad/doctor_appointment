<?php

namespace App\Http\Controllers\PatientLinks;

use App\Actions\Appointments\ChangeAppointmentStatus;
use App\Enums\AppointmentStatus;
use App\Enums\CancellationParty;
use App\Enums\ConfirmationMethod;
use App\Http\Controllers\Controller;
use App\Models\ClinicSettings;
use App\Models\Organization;
use App\Models\PatientAccessToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The link in a visit text (/v/{token}): the patient sees the visit and confirms or cancels it.
 * Only what they need is shown (their first name, the time, the provider, the place).
 */
class VisitLinkController extends Controller
{
    public function show(Request $request): Response
    {
        $link = $this->link($request);
        $visit = $link->appointment;
        $clinic = Organization::findOrFail($visit->organization_id);

        return Inertia::render('visit/Show', [
            'token' => $request->route('token'),
            'clinic' => $clinic->name,
            'visit' => [
                'first_name' => $link->patient->preferred_name ?: $link->patient->first_name,
                'when' => $visit->starts_at->setTimezone($visit->location->timezone)->format('l, F j \a\t g:i A'),
                'with' => trim("{$visit->provider->first_name} {$visit->provider->last_name}, {$visit->provider->credential_suffix}", ', '),
                'where' => $visit->visit_mode->value === 'telehealth' ? 'Video visit' : $visit->location->name,
                'video_url' => $visit->visit_mode->value === 'telehealth' ? $visit->provider->telehealth_url : null,
                'status' => $visit->status->value,
                'is_confirmed_by_patient' => $visit->confirmation_method === ConfirmationMethod::Link,
                // a request was never confirmed: withdrawing it is never a late cancellation
                'late_cancel' => $visit->status !== AppointmentStatus::Requested && ClinicSettings::current()->isLateCancellation($visit->starts_at) ? ClinicSettings::current()->late_cancel_policy : null,
            ],
        ]);
    }

    public function confirm(Request $request, ChangeAppointmentStatus $changeStatus): RedirectResponse
    {
        $visit = $this->link($request)->appointment;

        if ($visit->status === AppointmentStatus::Pending) {
            $changeStatus->handle($visit, AppointmentStatus::Confirmed);
        }
        if (in_array($visit->status, [AppointmentStatus::Confirmed, AppointmentStatus::Pending], true)) {
            $visit->forceFill(['confirmed_at' => now(), 'confirmation_method' => ConfirmationMethod::Link])->save();
        }

        return back()->with('success', 'Thanks! Your visit is confirmed.');
    }

    public function cancel(Request $request, ChangeAppointmentStatus $changeStatus): RedirectResponse
    {
        $visit = $this->link($request)->appointment;
        abort_unless($visit->status->canBecome(AppointmentStatus::Cancelled), 409);
        $wasRequest = $visit->status === AppointmentStatus::Requested;

        $changeStatus->handle($visit, AppointmentStatus::Cancelled, 'patient_request', CancellationParty::Patient);   // a request's inbox task closes with it

        return back()->with('success', $wasRequest ? 'Your request is withdrawn. Call or book again any time.' : 'Your visit is cancelled. Call the clinic to find a new time.');
    }

    /** The link, counted as used. */
    private function link(Request $request): PatientAccessToken
    {
        $link = $request->attributes->get('patient_link');
        $link->forceFill(['use_count' => $link->use_count + 1, 'last_used_at' => now()])->save();

        return $link;
    }
}
