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

/**
 * The open times on one day for the booking form (JSON), in the location's time; none, why, and the
 * next day within NEXT_OPEN_DAYS that has one, so the person booking doesn't hunt day by day.
 */
class FindOpenSlotsController extends Controller
{
    /** How far ahead the next open day is looked for. */
    public const NEXT_OPEN_DAYS = 28;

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
            'next_open' => $slots->isEmpty() ? $this->nextOpenDay($availability, $type, $provider, $location, $day) : null,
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
     * The first later day (from today, if the day asked for has passed) with an open time for this type.
     *
     * @param  Collection<int, Provider>|null  $provider
     * @return array{date: string, label: string}|null
     */
    private function nextOpenDay(AvailabilityService $availability, AppointmentType $type, ?Collection $provider, Location $location, CarbonImmutable $day): ?array
    {
        $from = $day->addDay()->startOfDay()->max(now($location->timezone)->startOfDay());
        $first = $availability->slots($type, $from, $from->addDays(self::NEXT_OPEN_DAYS), Actor::Staff, $provider, $location)->first();
        if ($first === null) {
            return null;
        }

        $local = $first['starts_at']->setTimezone($location->timezone);

        return ['date' => $local->toDateString(), 'label' => $local->format('l, M j')];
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
