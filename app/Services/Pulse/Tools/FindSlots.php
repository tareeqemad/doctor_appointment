<?php

namespace App\Services\Pulse\Tools;

use App\Enums\Actor;
use App\Models\AgentConversation;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Provider;
use App\Services\AvailabilityService;
use App\Services\Pulse\Schema\Param;
use App\Services\Pulse\ToolDenied;
use Carbon\CarbonImmutable;

/** Open times Pulse may offer for a visit type, in the location's own time. */
class FindSlots extends Tool
{
    use KnowsTheCaller;

    /** At most this many times per answer: more can't be read out on a call. */
    public const MAX_SLOTS = 12;

    /** Local hours that start each part of the day (morning until noon, afternoon until 5 PM). */
    public const PARTS_OF_DAY = ['morning' => [0, 12], 'afternoon' => [12, 17], 'evening' => [17, 24]];

    public function __construct(private AvailabilityService $availability) {}

    public function description(): string
    {
        return 'Open times for a visit type you may book, from a date for some days. Offer two or three, not the whole list.';
    }

    public function parameters(): array
    {
        return [
            Param::string('type')->required()->max(20)->describe('Visit type code from clinic_info.'),
            Param::date('from_date')->required()->describe('First day to look at, in the clinic\'s time.'),
            Param::integer('days')->between(1, 14)->describe('How many days from from_date (default 3).'),
            Param::id('provider')->describe('Only this provider.'),
            Param::id('location')->describe('Only this location.'),
            Param::oneOf('part_of_day', array_keys(self::PARTS_OF_DAY)),
        ];
    }

    public function handle(AgentConversation $conversation, array $input): array
    {
        $type = $this->bookableType($input['type']);
        $location = isset($input['location'])
            ? (Location::where('ulid', $input['location'])->where('is_active', true)->first() ?? throw new ToolDenied('unknown_location', 'No such location.'))
            : null;
        $providers = isset($input['provider'])
            ? collect([Provider::where('ulid', $input['provider'])->where('is_active', true)->first() ?? throw new ToolDenied('unknown_provider', 'No such provider.')])
            : null;
        $from = CarbonImmutable::parse($input['from_date'], $location?->timezone ?? Organization::current()->timezone)->startOfDay();

        $slots = $this->availability->slots($type, $from, $from->addDays($input['days'] ?? 3), Actor::Agent, $providers, $location);
        $names = Provider::whereIn('id', $slots->pluck('provider_id')->unique())->get()->keyBy('id');
        $sites = Location::whereIn('id', $slots->pluck('location_id')->unique())->get()->keyBy('id');
        [$fromHour, $toHour] = self::PARTS_OF_DAY[$input['part_of_day'] ?? ''] ?? [0, 24];

        return ['slots' => $slots
            ->filter(function (array $slot) use ($sites, $fromHour, $toHour) {
                $hour = (int) $slot['starts_at']->setTimezone($sites[$slot['location_id']]->timezone)->format('G');

                return $hour >= $fromHour && $hour < $toHour;
            })
            ->take(self::MAX_SLOTS)
            ->map(fn (array $slot) => [
                'starts_at' => $slot['starts_at']->toIso8601String(),
                'says' => $slot['starts_at']->setTimezone($sites[$slot['location_id']]->timezone)->format('l, F j \a\t g:i A'),
                'provider' => $names[$slot['provider_id']]->ulid,
                'provider_name' => "{$names[$slot['provider_id']]->first_name} {$names[$slot['provider_id']]->last_name}",
                'location' => $sites[$slot['location_id']]->ulid,
            ])->values()->all()];
    }
}
