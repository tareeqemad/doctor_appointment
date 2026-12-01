<?php

namespace App\Http\Controllers\PatientLinks;

use App\Actions\Appointments\BookAppointment;
use App\Enums\Actor;
use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\PatientAccessToken;
use App\Models\SlotOffer;
use App\Services\AvailabilityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The link in a "here are some times" text (/t/{token}, TextOpenTimes): the patient taps one and it is
 * booked. Each time is checked again when shown and when picked, so one taken since the text was
 * sent is never double-booked. Only one time per link can be picked. The patient books it, but the
 * front desk offered these times, so the clinic's rules apply (no approval step).
 */
class TimesLinkController extends Controller
{
    public function show(Request $request, AvailabilityService $availability): Response
    {
        $link = $this->link($request);
        $picked = $link->slotOffers->firstWhere('appointment_id', '!==', null);

        return Inertia::render('times/Show', [
            'token' => $request->route('token'),
            'clinic' => Organization::findOrFail($link->organization_id)->name,
            'first_name' => $link->patient->preferred_name ?: $link->patient->first_name,
            'picked' => $picked ? $this->describe($picked) : null,
            'times' => $picked ? [] : $link->slotOffers->map(fn (SlotOffer $offer) => [
                ...$this->describe($offer),
                'is_free' => $this->isFree($offer, $availability),
            ])->values(),
        ]);
    }

    public function pick(Request $request, BookAppointment $book): RedirectResponse
    {
        $link = $this->link($request);
        $request->validate(['time' => ['required', 'string']]);

        DB::transaction(function () use ($link, $request, $book) {
            PatientAccessToken::whereKey($link->id)->lockForUpdate()->first();   // one pick at a time per link
            $offers = $link->slotOffers()->with('appointmentType', 'provider', 'location', 'task')->get();
            if ($offers->whereNotNull('appointment_id')->isNotEmpty()) {
                throw ValidationException::withMessages(['time' => "You've already picked a time."]);
            }

            $offer = $offers->firstWhere('ulid', $request->input('time')) ?? throw ValidationException::withMessages(['time' => 'Pick one of the times shown.']);
            $visit = $book->handle($link->patient, $offer->appointmentType, $offer->provider, $offer->location, $offer->starts_at, Actor::PatientLink, $offer->visit_mode, offeredBy: Actor::Staff);
            $offer->update(['appointment_id' => $visit->id]);

            $offer->task?->status !== TaskStatus::Done && $offer->task?->update([
                'status' => TaskStatus::Done,
                'completed_at' => now(),
                'claimed_by_user_id' => null,
                'claimed_at' => null,
                'resolution' => 'The patient picked a texted time: '.$this->describe($offer)['when'].'.',
            ]);
        });

        return back()->with('success', "You're booked. We've texted you the details.");
    }

    /** The link, counted as used. */
    private function link(Request $request): PatientAccessToken
    {
        $link = $request->attributes->get('patient_link');
        $link->forceFill(['use_count' => $link->use_count + 1, 'last_used_at' => now()])->save();
        $link->load('slotOffers.provider', 'slotOffers.location', 'slotOffers.appointmentType');

        return $link;
    }

    /** @return array{ulid: string, when: string, with: string, where: string} */
    private function describe(SlotOffer $offer): array
    {
        return [
            'ulid' => $offer->ulid,
            'when' => $offer->starts_at->setTimezone($offer->location->timezone)->format('l, F j \a\t g:i A'),
            'with' => trim("{$offer->provider->first_name} {$offer->provider->last_name}, {$offer->provider->credential_suffix}", ', '),
            'where' => $offer->visit_mode->value === 'telehealth' ? 'Video visit' : $offer->location->name,
        ];
    }

    private function isFree(SlotOffer $offer, AvailabilityService $availability): bool
    {
        return $availability->slots($offer->appointmentType, $offer->starts_at, $offer->starts_at->addDay(), Actor::Staff, collect([$offer->provider]), $offer->location)
            ->contains(fn (array $slot) => $slot['starts_at']->equalTo($offer->starts_at));
    }
}
