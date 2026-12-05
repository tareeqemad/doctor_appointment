<?php

namespace App\Http\Controllers\PatientLinks;

use App\Actions\Appointments\ChangeAppointmentStatus;
use App\Actions\Appointments\MessageAboutAppointment;
use App\Actions\Appointments\MoveAppointment;
use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Enums\CancellationParty;
use App\Enums\ConfirmationMethod;
use App\Enums\MessagePrivacy;
use App\Http\Controllers\Controller;
use App\Http\Requests\PatientLinks\UnlockLinkRequest;
use App\Models\Appointment;
use App\Models\Organization;
use App\Models\OrganizationSettings;
use App\Models\PatientAccessToken;
use App\Services\AvailabilityService;
use App\Support\Messaging\ClientTime;
use App\Support\PatientLinks\LinkStepUp;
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
        // a discreet client's link shows who and where only after their date of birth: someone else may hold the phone
        $locked = $link->patient->messagePrivacy() === MessagePrivacy::Discreet && ! LinkStepUp::isDone($request, $link);

        return Inertia::render('visit/Show', [
            'token' => $request->route('token'),
            'clinic' => $clinic->name,
            'visit' => [
                'first_name' => $link->patient->preferred_name ?: $link->patient->first_name,
                'when' => ClientTime::say($visit->starts_at, $link->patient, $visit->location->timezone, 'l, F j \a\t g:i A'),   // their time
                'details_locked' => $locked,
                'with' => $locked ? null : $visit->provider->display_name,
                'where' => $locked ? null : $visit->visit_mode->placeForPatients($visit->location),
                // the way in, from minutes before (the join reminder): shown with the other details
                'video' => $locked ? null : $visit->videoForClient($link->patient),
                'status' => $visit->status->value,
                'is_confirmed_by_patient' => $visit->confirmation_method === ConfirmationMethod::Link,
                // a request was never confirmed: withdrawing it is never a late cancellation
                'late_cancel' => $visit->status !== AppointmentStatus::Requested && OrganizationSettings::current()->isLateCancellation($visit->starts_at) ? OrganizationSettings::current()->late_cancel_policy : null,
                // a new time online: when the clinic books this visit online at all (the same rules as its booking page)
                'can_move' => $this->may($link, 'move') && $this->canMove($visit),
                // the session's contact cancels; a partner or family member confirms they're coming
                'can_cancel' => $this->may($link, 'cancel'),
                'location_today' => now($visit->location->timezone)->toDateString(),
                // their first session: what to expect (forms still to fill in come by their own link)
                'is_first' => $link->patient_id === $visit->patient_id && $visit->isClientsFirst(),
                'forms_waiting' => $link->patient->forms()->open()->count(),
            ],
        ]);
    }

    /** Their date of birth: the details open in this browser (LinkStepUp). */
    public function unlock(UnlockLinkRequest $request): RedirectResponse
    {
        $wrong = LinkStepUp::attempt($request, $this->link($request), $request->validated('date_of_birth'));

        return $wrong === null ? back() : back()->withErrors(['date_of_birth' => $wrong]);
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

        return back()->with('success', clinic_words('Thanks! Your :visit is confirmed.'));
    }

    public function cancel(Request $request, ChangeAppointmentStatus $changeStatus): RedirectResponse
    {
        $link = $this->link($request);
        $visit = $link->appointment;
        abort_unless($this->may($link, 'cancel') && $visit->status->canBecome(AppointmentStatus::Cancelled), 409);
        $wasRequest = $visit->status === AppointmentStatus::Requested;

        $changeStatus->handle($visit, AppointmentStatus::Cancelled, 'patient_request', CancellationParty::Patient);   // a request's inbox task closes with it

        return back()->with('success', $wasRequest ? 'Your request is withdrawn. Call or book again any time.' : clinic_words('Your :visit is cancelled. Call the clinic to find a new time.'));
    }

    /** Open times for this visit on a day: same visit, provider and place, under the booking page's rules. */
    public function slots(Request $request, AvailabilityService $availability): JsonResponse
    {
        $link = $this->link($request);
        $visit = $link->appointment;
        abort_unless($this->may($link, 'move') && $this->canMove($visit), 409);
        $date = $request->validate(['date' => ['required', 'date_format:Y-m-d']])['date'];
        $day = CarbonImmutable::parse($date, $visit->location->timezone)->startOfDay();

        return response()->json($availability->slots($visit->appointmentType, $day, $day->addDay(), Actor::PatientLink, collect([$visit->provider]), $visit->location)
            ->reject(fn (array $slot) => $slot['starts_at']->equalTo($visit->starts_at))
            ->map(fn (array $slot) => ['starts_at' => $slot['starts_at']->toIso8601String(), 'time' => ClientTime::say($slot['starts_at'], $link->patient, $visit->location->timezone, 'g:i A')])
            ->values());
    }

    /**
     * Move the visit to a time they picked (MoveAppointment: it keeps its approval with the same
     * provider). The link was texted to the phone on their chart, so whoever holds it proved that
     * phone. They land on the new visit's page.
     */
    public function move(Request $request, MoveAppointment $move, MessageAboutAppointment $messageAbout): RedirectResponse
    {
        $link = $this->link($request);
        $visit = $link->appointment;
        abort_unless($this->may($link, 'move') && $this->canMove($visit), 409);
        $startsAt = CarbonImmutable::parse($request->validate(['starts_at' => ['required', 'date']])['starts_at'])->utc();

        $moved = $move->handle($visit, $visit->provider, $startsAt, Actor::PatientLink, provenPhoneHash: $visit->patient->textablePhone()?->number_hash);

        return to_route('visit-link.show', $messageAbout->link($moved))->with('success', $moved->status === AppointmentStatus::Requested
            ? clinic_words('Asked for the new time: your :visit stays as it was until the clinic answers.')
            : 'Moved. See you then!');
    }

    /** What this link lets its holder do (MessageAboutAppointment::link): the contact all of it, anyone with them confirm. */
    private function may(PatientAccessToken $link, string $action): bool
    {
        return in_array($action, $link->scopes, true);
    }

    /** A visit still to come, of a type the clinic books online. */
    private function canMove(Appointment $visit): bool
    {
        return in_array($visit->status, AppointmentStatus::stillToCome(), true)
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
