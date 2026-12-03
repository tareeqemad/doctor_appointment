<?php

namespace App\Support\Settings;

use App\Models\AgentEscalationRule;
use App\Models\ApiClient;
use App\Models\OrganizationSettings;

/**
 * Whether Pulse may answer this clinic's phone, and what is missing. Live calls need every crisis
 * rule approved by a clinician (Pulse also checks clinic_info.safety_ready) and someone to text in
 * a crisis; a token is how Pulse connects.
 */
final class PulseReadiness
{
    /** @return array{ready: bool, missing: list<array{label: string, route: string}>} */
    public static function check(): array
    {
        $missing = array_values(array_filter([
            AgentEscalationRule::crisisRulesApproved() ? null : ['label' => 'A clinician approves every crisis rule', 'route' => route('settings.pulse-safety.index')],
            OrganizationSettings::current()->urgent_alert_phone ? null : ['label' => 'Choose who is texted in a crisis', 'route' => route('settings.crisis-alerts')],
            ApiClient::where('is_active', true)->exists() ? null : ['label' => 'Create a connection token for Pulse', 'route' => route('settings.pulse')],
        ]));

        return ['ready' => $missing === [], 'missing' => $missing];
    }
}
