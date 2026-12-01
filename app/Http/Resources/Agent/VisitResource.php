<?php

namespace App\Http\Resources\Agent;

use App\Models\Appointment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A visit as Pulse sees it: enough to say it out loud and to act on it, nothing clinical.
 *
 * @mixin Appointment
 */
class VisitResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $this->resource->loadMissing('appointmentType', 'provider', 'location');

        return [
            'appointment' => $this->ulid,
            'status' => $this->status->value,
            'starts_at' => $this->starts_at->toIso8601String(),
            'says' => $this->starts_at->setTimezone($this->location->timezone)->format('l, F j \a\t g:i A'),
            'visit_type' => $this->appointmentType->name,
            'provider_name' => "{$this->provider->first_name} {$this->provider->last_name}",
            'location_name' => $this->location->name,
            'visit_mode' => $this->visit_mode->value,
            'hold_expires_at' => $this->status->value === 'pending' ? $this->hold_expires_at?->toIso8601String() : null,
        ];
    }
}
