<?php

namespace App\Http\Controllers\Portal;

use App\Enums\AppointmentStatus;
use App\Enums\PatientFormStatus;
use App\Enums\VisitMode;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\OrganizationSettings;
use App\Models\PatientAccessGrant;
use App\Models\PatientForm;
use App\Support\Messaging\ClientTime;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A client's portal home at one clinic: what's still to do (their details, forms to fill in), their
 * sessions ahead, and the forms they've done. Their own chart only (the grant the 'portal' middleware found).
 */
class HomeController extends Controller
{
    /** Sessions and finished forms shown: a client has a few, never a list to page through. */
    private const SHOWN = 10;

    public function index(Request $request): Response
    {
        /** @var PatientAccessGrant $grant */
        $grant = $request->attributes->get('portal_grant');
        $patient = $grant->patient;

        $forms = $patient->forms()->with('template')
            ->whereIn('status', [...PatientFormStatus::open(), PatientFormStatus::Completed])
            ->orderByRaw("status = 'completed'")->orderByDesc('id')->limit(30)->get();

        $sessions = $patient->sessions()->expectedAhead()->with('provider', 'location', 'appointmentType')
            ->orderBy('starts_at')->limit(self::SHOWN)->get();

        return Inertia::render('portal/Home', [
            'clinic' => OrganizationSettings::current()->messageName(),
            'first_name' => $patient->preferred_name ?: $patient->first_name,
            'clinics' => $request->user('portal')->clinics()->count(),
            'needs_details' => $patient->date_of_birth === null,
            'documents' => $patient->superbills()->whereNotNull('shared_at')->count(),
            'to_do' => $forms->filter(fn (PatientForm $form) => $form->status->isOpen())->values()->map(fn (PatientForm $form) => [
                'ulid' => $form->ulid,
                'name' => $form->template->name,
                'is_started' => $form->status === PatientFormStatus::Started,
            ]),
            'done' => $forms->reject(fn (PatientForm $form) => $form->status->isOpen())->take(self::SHOWN)->values()->map(fn (PatientForm $form) => [
                'ulid' => $form->ulid,
                'name' => $form->template->name,
                'on' => $form->completed_at?->setTimezone($patient->timezone() ?? config('app.timezone'))->format('M j, Y'),
            ]),
            'sessions' => $sessions->map(fn (Appointment $session) => [
                'ulid' => $session->ulid,
                'when' => ClientTime::say($session->starts_at, $patient, $session->location->timezone, 'l, F j \a\t g:i A'),
                'what' => $session->appointmentType->name,
                'with' => $session->provider->display_name,
                'where' => $session->visit_mode->placeForPatients($session->location),
                'is_video' => $session->visit_mode === VisitMode::Telehealth,
                // a video link only once the session is confirmed: a request may still be declined
                'video_url' => $session->visit_mode === VisitMode::Telehealth && $session->status === AppointmentStatus::Confirmed ? $session->provider->telehealth_url : null,
                'is_requested' => in_array($session->status, [AppointmentStatus::Requested, AppointmentStatus::Pending], true),
            ]),
        ]);
    }
}
