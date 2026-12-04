<?php

namespace App\Http\Resources;

use App\Models\Location;
use App\Models\Provider;
use App\Models\ProviderLicense;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A provider on the Providers page: the row and what its edit form needs.
 *
 * @mixin Provider
 */
class ProviderResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            ...$this->only('ulid', 'first_name', 'last_name', 'credential_suffix', 'discipline', 'npi', 'color', 'target_panel_size', 'is_bookable', 'is_active'),
            'name' => $this->display_name,
            'initials' => mb_strtoupper(mb_substr($this->first_name, 0, 1).mb_substr($this->last_name, 0, 1)),
            'new_patient_policy' => $this->new_patient_policy->value,
            'new_patient_policy_label' => $this->new_patient_policy->label(),
            'locations' => $this->locations->map(fn (Location $location) => $location->only('ulid', 'name')),
            'has_sign_in' => $this->user_id !== null,
            'telehealth_url' => $this->telehealth_url,
            'taxonomy_code' => $this->taxonomy_code,
            'supervisor' => $this->supervisor?->ulid,
            'superbill_shows' => $this->superbill_shows->value,
            'licenses' => $this->licenses->map(fn (ProviderLicense $license) => [
                'state' => $license->state,
                'license_number' => $license->license_number,
                'expires_on' => $license->expires_on?->toDateString(),
                'is_expired' => $license->expires_on?->isPast() ?? false,
            ]),
        ];
    }
}
