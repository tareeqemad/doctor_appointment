<?php

namespace App\Http\Resources\Settings;

use App\Models\Location;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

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
        ];
    }
}
