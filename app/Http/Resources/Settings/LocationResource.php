<?php

namespace App\Http\Resources\Settings;

use App\Models\Location;
use App\Models\LocationHour;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * A location on Settings → Locations: the row and what its edit form needs.
 *
 * @mixin Location
 */
class LocationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            ...$this->only('ulid', 'name', 'phone', 'address_line1', 'address_line2', 'city', 'state', 'postal_code', 'timezone', 'is_active'),
            'phone_display' => phone_format($this->phone),
            'address' => collect([$this->address_line1, $this->address_line2, trim("{$this->city}, {$this->state} {$this->postal_code}", ', ')])
                ->filter()
                ->implode(', '),
            'timezone_label' => config('ui.timezones')[$this->timezone] ?? $this->timezone,
            'providers_count' => $this->providers_count,
            // the week, Sunday first: open or not, and when (for the form); and in a few words (for the list)
            'hours' => collect(range(0, 6))->map(fn (int $day) => [
                'day' => $day,
                'open' => ($hours = $this->hours->firstWhere('day_of_week', $day)) !== null,
                'opens' => substr($hours->opens_at ?? '09:00', 0, 5),
                'closes' => substr($hours->closes_at ?? '17:00', 0, 5),
            ])->all(),
            'hours_label' => self::hoursLabel($this->hours),
        ];
    }

    /**
     * "Mon–Fri 9 AM–5 PM": days with the same hours run together; others are listed after.
     *
     * @param  Collection<int, LocationHour>  $hours
     */
    private static function hoursLabel(Collection $hours): string
    {
        if ($hours->isEmpty()) {
            return 'No office hours';
        }

        $clock = fn (string $time) => str_replace(':00', '', date('g:i A', strtotime($time)));
        $days = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

        return $hours->sortBy('day_of_week')
            ->chunkWhile(fn (LocationHour $hour, int $key, Collection $run) => $hour->day_of_week === $run->last()->day_of_week + 1
                && [$hour->opens_at, $hour->closes_at] === [$run->last()->opens_at, $run->last()->closes_at])
            ->map(fn (Collection $run) => ($run->count() > 1 ? "{$days[$run->first()->day_of_week]}–{$days[$run->last()->day_of_week]}" : $days[$run->first()->day_of_week])
                .' '.$clock($run->first()->opens_at).'–'.$clock($run->first()->closes_at))
            ->implode(', ');
    }
}
