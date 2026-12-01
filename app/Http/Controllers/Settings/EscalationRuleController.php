<?php

namespace App\Http\Controllers\Settings;

use App\Enums\EscalationAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateEscalationRuleRequest;
use App\Models\AgentEscalationRule;
use App\Models\Provider;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings → Pulse safety: what Pulse does in a crisis and what it never handles. A rule counts only
 * once a clinician of the clinic (a user linked to an active provider) approved its current words;
 * any change sends it back for approval, as a new version.
 */
class EscalationRuleController extends Controller
{
    public function index(Request $request): Response
    {
        $rules = AgentEscalationRule::with('approvedBy')->orderByRaw("rule_type = 'red_flag' DESC")->orderBy('id')->get();

        return Inertia::render('settings/PulseSafety', [
            'rules' => $rules->map(fn (AgentEscalationRule $rule) => [
                'ulid' => $rule->ulid,
                'name' => $rule->name,
                'rule_type' => $rule->rule_type->value,
                'rule_type_label' => $rule->rule_type->label(),
                'action' => $rule->action->value,
                'action_label' => $rule->action->label(),
                'description' => $rule->match_definition['description'] ?? '',
                'examples' => $rule->match_definition['examples'] ?? [],
                'guidance' => $rule->match_definition['guidance'] ?? [],
                'script_text' => $rule->script_text,
                'version' => $rule->version,
                'is_active' => $rule->is_active,
                'approved' => $rule->isApproved() ? "Approved by {$rule->approvedBy?->name} on {$rule->approved_at->format('m/d/Y')}" : null,
            ]),
            'actions' => enum_options(EscalationAction::class),
            'isReady' => AgentEscalationRule::crisisRulesApproved(),
            'canApprove' => $this->clinicianOf($request) !== null,
        ]);
    }

    public function update(UpdateEscalationRuleRequest $request, AgentEscalationRule $rule): RedirectResponse
    {
        $rule->update([
            'match_definition' => ['description' => $request->input('description'), 'examples' => array_values($request->input('examples')), 'guidance' => array_values($request->input('guidance', []))],
            'script_text' => $request->input('script_text'),
            'action' => $request->input('action'),
            'is_active' => $request->boolean('is_active', true),
            'version' => $rule->version + 1,
            'approved_at' => null,
            'approved_by_user_id' => null,
        ]);

        return back()->with('warning', "{$rule->name} saved. It needs a clinician's approval again before Pulse follows it.");
    }

    public function approve(Request $request, AgentEscalationRule $rule): RedirectResponse
    {
        abort_if($this->clinicianOf($request) === null, 403, 'Only a clinician of the clinic can approve what Pulse says.');

        $rule->update(['approved_at' => now(), 'approved_by_user_id' => $request->user()->id]);

        return back()->with('success', "{$rule->name} approved.");
    }

    private function clinicianOf(Request $request): ?Provider
    {
        return Provider::where('user_id', $request->user()->id)->where('is_active', true)->first();
    }
}
