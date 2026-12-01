<?php

namespace App\Services\Pulse\Tools;

use App\Enums\AllowedVisitMode;
use App\Models\AgentConversation;
use App\Models\AgentEscalationRule;
use App\Models\AppointmentType;
use App\Models\ClinicSettings;
use App\Models\Location;
use App\Models\Organization;

/** The clinic, its sites, what Pulse may book and the safety rules: all it may say before knowing the caller. */
class ClinicInfo extends Tool
{
    public function description(): string
    {
        return 'The clinic, its locations, the visit types you may book, the late-cancellation policy and the approved safety rules. Call it first. Take no live calls while safety_ready is false.';
    }

    public function handle(AgentConversation $conversation, array $input): array
    {
        $clinic = Organization::current();
        $settings = ClinicSettings::current();

        return [
            'clinic' => $clinic->name,
            'timezone' => $clinic->timezone,
            'locations' => Location::where('is_active', true)->orderBy('name')->get()->map(fn (Location $location) => [
                'id' => $location->ulid,
                'name' => $location->name,
                'phone' => phone_format($location->phone),
                'timezone' => $location->timezone,
                'address' => collect([$location->address_line1, $location->address_line2, trim("{$location->city}, {$location->state} {$location->postal_code}", ', ')])->filter()->implode(', '),
            ])->all(),
            'visit_types' => AppointmentType::where('is_active', true)->where('can_agent_book', true)->orderBy('name')->get()->map(fn (AppointmentType $type) => [
                'code' => $type->code,
                'name' => $type->name,
                'minutes' => $type->default_duration_minutes,
                'category' => $type->category->value,
                'modes' => $type->allowed_visit_mode === AllowedVisitMode::Either ? ['in_person', 'telehealth'] : [$type->allowed_visit_mode->value],
                // whose bookings wait for the clinic (never | new_patients | always): the booking's status says how it went
                'staff_approval' => $type->approval_policy->value,
            ])->all(),
            'late_cancellation' => $settings->late_cancel_hours > 0 ? ['hours' => $settings->late_cancel_hours, 'policy' => $settings->late_cancel_policy] : null,
            // Pulse takes no live calls until a clinician approved every crisis rule (Settings → Pulse safety).
            'safety_ready' => AgentEscalationRule::crisisRulesApproved(),
            'safety_rules' => AgentEscalationRule::where('is_active', true)->whereNotNull('approved_at')->orderBy('id')->get()->map(fn (AgentEscalationRule $rule) => [
                'rule' => $rule->ulid,
                'name' => $rule->name,
                'kind' => $rule->rule_type->value,
                'action' => $rule->action->value,
                'when' => $rule->match_definition['description'] ?? '',
                'examples' => $rule->match_definition['examples'] ?? [],
                'guidance' => $rule->match_definition['guidance'] ?? [],
                'script' => $rule->script_text,
            ])->all(),
        ];
    }
}
