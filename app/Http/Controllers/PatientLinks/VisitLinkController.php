<?php

namespace App\Http\Controllers\PatientLinks;

use App\Actions\Appointments\ChangeAppointmentStatus;
use App\Actions\Appointments\MoveAppointment;
use App\Actions\Appointments\TextAboutAppointment;
use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Enums\CancellationParty;
use App\Enums\ConfirmationMethod;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\ClinicSettings;
use App\Models\Organization;
use App\Models\PatientAccessToken;
use App\Services\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The link in a visit text (/v/{token}): the patient sees the visit and confirms, cancels or moves it.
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
                // a new time online: when the clinic books this visit online at all (the same rules as its booking page)
                'can_move' => $this->canMove($visit),
                'location_today' => now($visit->location->timezone)->toDateString(),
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

    /** Open times for this visit on a day: same visit, provider and place, under the booking page's rules. */
    public function slots(Request $request, AvailabilityService $availability): JsonResponse
    {
        $visit = $this->link($request)->appointment;
        abort_unless($this->canMove($visit), 409);
        $date = $request->validate(['date' => ['required', 'date_format:Y-m-d']])['date'];
        $day = CarbonImmutable::parse($date, $visit->location->timezone)->startOfDay();

        return response()->json($availability->slots($visit->appointmentType, $day, $day->addDay(), Actor::PatientLink, collect([$visit->provider]), $visit->location)
            ->reject(fn (array $slot) => $slot['starts_at']->equalTo($visit->starts_at))
            ->map(fn (array $slot) => ['starts_at' => $slot['starts_at']->toIso8601String(), 'time' => $slot['starts_at']->setTimezone($visit->location->timezone)->format('g:i A')])
            ->values());
    }

    /**
     * Move the visit to a time they picked (MoveAppointment: it keeps its approval with the same
     * provider). The link was texted to the phone on their chart, so whoever holds it proved that
     * phone. They land on the new visit's page.
     */
    public function move(Request $request, MoveAppointment $move, TextAboutAppointment $textAbout): RedirectResponse
    {
        $visit = $this->link($request)->appointment;
        abort_unless($this->canMove($visit), 409);
        $startsAt = CarbonImmutable::parse($request->validate(['starts_at' => ['required', 'date']])['starts_at'])->utc();

        $moved = $move->handle($visit, $visit->provider, $startsAt, Actor::PatientLink, provenPhoneHash: $visit->patient->textablePhone()?->number_hash);

        return to_route('visit-link.show', $textAbout->link($moved))->with('success', $moved->status === AppointmentStatus::Requested
            ? 'Asked for the new time: your visit stays as it was until the clinic answers.'
            : 'Moved. See you then!');
    }

    /** A visit still to come, of a type the clinic books online. */
    private function canMove(Appointment $visit): bool
    {
        return in_array($visit->status, [AppointmentStatus::Confirmed, AppointmentStatus::Requested], true)
            && $visit->starts_at->isFuture()
            && $visit->appointmentType->can_patient_book
            && $visit->appointmentType->is_active;
    }

    /** The link, counted as used. */
    private function link(Request $request): PatientAccessToken
    {
        $link = $request->attributes->get('patient_link');
        $link->forceFill(['use_count' => $link->use_count + 1, 'last_used_at' => now()])->save();

        return $link;
    }
}
