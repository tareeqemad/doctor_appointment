<?php

namespace App\Http\Controllers\Appointments;

use App\Enums\Actor;
use App\Http\Controllers\Controller;
use App\Http\Requests\Appointments\FindOpenSlotsRequest;
use App\Models\AppointmentType;
use App\Models\Location;
use App\Models\Provider;
use App\Services\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;

/** The open times on one day for the booking form (JSON), in the location's time; none, and why. */
class FindOpenSlotsController extends Controller
{
    public function __invoke(FindOpenSlotsRequest $request, AvailabilityService $availability): JsonResponse
    {
        $type = AppointmentType::firstWhere('code', $request->input('type'));
        $location = Location::firstWhere('ulid', $request->input('location'));
        $provider = $request->filled('provider') ? Provider::where('ulid', $request->input('provider'))->get() : null;
        $day = CarbonImmutable::parse($request->input('date'), $location->timezone);

        $slots = $availability->slots($type, $day->startOfDay(), $day->addDay()->startOfDay(), Actor::Staff, $provider, $location);
        $providers = Provider::whereIn('id', $slots->pluck('provider_id')->unique())->get()->keyBy('id');

        return response()->json([
            'why_none' => $slots->isEmpty() ? $this->whyNone($availability, $provider, $location, $day) : null,
            'slots' => $slots->map(function (array $slot) use ($location, $providers) {
                $local = $slot['starts_at']->setTimezone($location->timezone);

                return [
                    'starts_at' => $slot['starts_at']->toIso8601String(),
                    'time' => $local->format('g:i A'),
                    'minute' => $local->hour * 60 + $local->minute,
                    'provider' => $providers[$slot['provider_id']]->ulid,
                    'provider_name' => $providers[$slot['provider_id']]->full_name,
                ];
            })->values(),
        ]);
    }

    /**
     * Why a day has no open time, so the person booking knows what to change.
     *
     * @param  Collection<int, Provider>|null  $provider
     */
    private function whyNone(AvailabilityService $availability, ?Collection $provider, Location $location, CarbonImmutable $day): string
    {
        if ($day->endOfDay()->isPast()) {
            return 'That day has passed. Pick today or a later day.';
        }

        $working = $availability->workingBlocks($provider ?? Provider::where('is_active', true)->get(), $location, $day)->filter->isNotEmpty();
        if ($working->isEmpty()) {
            return $provider
                ? "{$provider->first()->full_name} doesn't work on {$day->format('l')}s here. Try another day or provider."
                : "No one works on {$day->format('l')}s here. Try another day.";
        }

        return 'Fully booked that day (or away). Try another day'.($provider ? ' or provider.' : '.');
    }
}
