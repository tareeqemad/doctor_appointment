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

/** The open times on one day for the booking form (JSON), in the location's time. */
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

        return response()->json($slots->map(fn (array $slot) => [
            'starts_at' => $slot['starts_at']->toIso8601String(),
            'time' => $slot['starts_at']->setTimezone($location->timezone)->format('g:i A'),
            'minute' => (int) $slot['starts_at']->setTimezone($location->timezone)->format('G') * 60 + (int) $slot['starts_at']->setTimezone($location->timezone)->format('i'),
            'provider' => $providers[$slot['provider_id']]->ulid,
            'provider_name' => "{$providers[$slot['provider_id']]->first_name} {$providers[$slot['provider_id']]->last_name}",
        ])->values());
    }
}
