<?php

namespace App\Http\Resources\Platform;

use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A clinic in the platform console: business data only, never patient data.
 *
 * @mixin Organization
 */
class ClinicResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $subscription = $this->latestSubscription;

        return [
            'ulid' => $this->ulid,
            'name' => $this->name,
            'is_active' => $this->is_active,
            'plan' => $subscription?->plan->name,
            'status' => $subscription ? badge($subscription->status) : null,
            'provider_seats' => $subscription?->provider_seats,
            'active_providers' => $this->active_providers_count,
            'monthly_revenue_cents' => $subscription?->monthlyRevenueCents() ?? 0,
            'trial_ends_on' => $subscription?->trial_ends_on?->format('M j, Y'),
            'joined_on' => $this->created_at->format('M j, Y'),
        ];
    }
}
