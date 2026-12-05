<?php

namespace App\Http\Controllers\Booking;

use App\Actions\Appointments\BookAppointment;
use App\Actions\Patients\FindOrRegisterPatient;
use App\Enums\Actor;
use App\Enums\AllowedVisitMode;
use App\Enums\AppointmentStatus;
use App\Enums\ConsentSource;
use App\Enums\VerificationMethod;
use App\Enums\VisitMode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Booking\BookOnlineRequest;
use App\Http\Requests\Booking\FindBookingSlotsRequest;
use App\Models\AppointmentType;
use App\Models\IdentityVerification;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientContact;
use App\Models\Provider;
use App\Services\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * The clinic's public booking page (/book/{clinic ulid}): patients pick a visit the clinic offers
 * online, a time, and say who they are. No account; nothing about the patient goes in a URL.
 */
class BookingController extends Controller
{
    public function show(): Response
    {
        $clinic = Organization::findOrFail(tenant_id());

        return Inertia::render('booking/Show', [
            'clinic' => $clinic->only('ulid', 'name'),
            'locations' => Location::where('is_active', true)->orderBy('name')->get()->map(fn (Location $location) => [
                'value' => $location->ulid,
                'label' => $location->name,
                'address' => collect([$location->address_line1, trim("{$location->city}, {$location->state}", ', ')])->filter()->implode(', '),
                'today' => CarbonImmutable::now($location->timezone)->toDateString(),
            ]),
            'types' => AppointmentType::where('is_active', true)->where('can_patient_book', true)->orderBy('name')->get()->map(fn (AppointmentType $type) => [
                'value' => $type->code,
                'label' => $type->name,
                'minutes' => $type->default_duration_minutes,
                'max_days_ahead' => $type->max_days_ahead,
                'modes' => $type->allowed_visit_mode === AllowedVisitMode::Either ? enum_options(VisitMode::class) : [['value' => $type->allowed_visit_mode->value, 'label' => $type->allowed_visit_mode->label()]],
            ]),
            'states' => config('ui.us_states'),
            'referralSources' => constants('referral_sources'),
            'relationships' => collect(constants('contact_relationships'))->whereIn('value', PatientContact::GUARDIAN_RELATIONSHIPS)->values(),
            'adultAge' => Patient::ADULT_AGE,
        ]);
    }

    public function slots(FindBookingSlotsRequest $request, AvailabilityService $availability): JsonResponse
    {
        $location = Location::firstWhere('ulid', $request->input('location'));
        $day = CarbonImmutable::parse($request->input('date'), $location->timezone);

        $slots = $availability->slots(AppointmentType::firstWhere('code', $request->input('type')), $day->startOfDay(), $day->addDay()->startOfDay(), Actor::PatientLink, location: $location);
        $providers = Provider::whereIn('id', $slots->pluck('provider_id')->unique())->get()->keyBy('id');

        return response()->json($slots->map(fn (array $slot) => [
            'starts_at' => $slot['starts_at']->toIso8601String(),
            'time' => $slot['starts_at']->setTimezone($location->timezone)->format('g:i A'),
            'provider' => $providers[$slot['provider_id']]->ulid,
            'provider_name' => trim("{$providers[$slot['provider_id']]->first_name} {$providers[$slot['provider_id']]->last_name}, {$providers[$slot['provider_id']]->credential_suffix}", ', '),
        ])->values());
    }

    public function store(BookOnlineRequest $request, string $clinic, FindOrRegisterPatient $findOrRegister, BookAppointment $bookAppointment): RedirectResponse
    {
        $location = Location::firstWhere('ulid', $request->input('location'));
        $provider = Provider::firstWhere('ulid', $request->input('provider'));

        // One transaction: a time taken a moment ago leaves no new chart behind.
        $appointment = DB::transaction(function () use ($request, $findOrRegister, $bookAppointment, $provider, $location) {
            $patient = $findOrRegister->handle($request->person(), ConsentSource::PatientLink);
            // the number they confirmed is on this chart (theirs, or their guardian's): as good as a code on a call (kept, like one)
            if (Patient::whereKey($patient->id)->onNumber($request->provenPhoneHash())->exists()) {
                IdentityVerification::create(['patient_id' => $patient->id, 'method' => VerificationMethod::SmsCode, 'is_successful' => true, 'risk_signals' => []]);
            }

            return $bookAppointment->handle(
                $patient,
                AppointmentType::firstWhere('code', $request->input('type')),
                $provider,
                $location,
                CarbonImmutable::parse($request->input('starts_at'))->utc(),
                Actor::PatientLink,
                VisitMode::from($request->input('visit_mode')),
                $request->input('patient_note'),
                provenPhoneHash: $request->provenPhoneHash(),
            );
        });

        // Shown once on the next page (the session, never the URL).
        return to_route('booking.booked', $clinic)->with('booking', [
            'when' => $appointment->localStart()->format('l, F j \a\t g:i A'),
            'with' => $provider->display_name,
            'where' => $appointment->visit_mode === VisitMode::Telehealth ? clinic_words('Video :visit: the link comes with your reminder') : $location->name,
            'needs_approval' => $appointment->status === AppointmentStatus::Requested,
        ]);
    }

    public function booked(Request $request, string $clinic): HttpResponse
    {
        $booking = $request->session()->get('booking');

        return $booking
            ? Inertia::render('booking/Booked', ['clinic' => Organization::findOrFail(tenant_id())->only('ulid', 'name'), 'booking' => $booking])->toResponse($request)
            : to_route('booking.show', $clinic);
    }
}
