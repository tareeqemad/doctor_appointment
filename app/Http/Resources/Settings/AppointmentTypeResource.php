<?php

namespace App\Http\Resources\Settings;

use App\Models\AppointmentType;
use App\Models\Provider;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A visit type on Settings → Visit types: the row and what its edit form needs.
 *
 * @mixin AppointmentType
 */
class AppointmentTypeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            ...$this->only('code', 'name', 'default_duration_minutes', 'buffer_before_minutes', 'buffer_after_minutes', 'color', 'max_days_ahead', 'recall_interval_days',
                'is_referral_required', 'is_prior_auth_required', 'can_agent_book', 'can_patient_book', 'has_new_patient_forms', 'is_active'),
            'procedure_code' => $this->procedure_code,
            'fee' => $this->fee_cents === null ? null : $this->fee_cents / 100,
            'fee_label' => $this->fee_cents === null ? null : money($this->fee_cents),
            'category' => $this->category->value,
            'category_label' => $this->category->label(),
            'specialty' => $this->specialty?->code,
            'specialty_label' => $this->specialty?->name,
            'audience' => $this->audience->value,
            'audience_label' => $this->audience->label(),
            'has_sessions' => (bool) ($this->has_sessions ?? false),   // then who it's for stays as it is
            'allowed_visit_mode' => $this->allowed_visit_mode->value,
            'allowed_visit_mode_label' => $this->allowed_visit_mode->label(),
            'approval_policy' => $this->approval_policy->value,
            'approval_policy_label' => $this->approval_policy->label(),
            'waiting_requests' => $this->waiting_requests ?? 0,
            'min_notice_hours' => intdiv($this->min_notice_minutes, 60),
            'providers' => $this->providers->map(fn (Provider $provider) => [
                'ulid' => $provider->ulid,
                'name' => $provider->display_name,
                'color' => $provider->color,
            ]),
        ];
    }
}
