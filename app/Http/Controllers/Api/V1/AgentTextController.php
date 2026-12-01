<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Agent\TriageText;
use App\Enums\Direction;
use App\Enums\EscalationRuleType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\TriageTextRequest;
use App\Http\Resources\Agent\SafetyRuleResource;
use App\Http\Resources\Agent\TextResource;
use App\Models\AgentEscalationRule;
use App\Models\PatientMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Patients' texts for Pulse to read against the clinic's red-flag rules: Pulse asks for the ones
 * waiting (oldest first, with the approved red-flag rules) and answers each (TriageText). Pulse pulls, so a text that came while
 * Pulse was down is read when it is back.
 */
class AgentTextController extends Controller
{
    /** How many texts one request hands over. */
    private const BATCH = 50;

    public function index(): AnonymousResourceCollection
    {
        $redFlags = AgentEscalationRule::where('is_active', true)->whereNotNull('approved_at')->where('rule_type', EscalationRuleType::RedFlag)->orderBy('id')->get();

        return TextResource::collection(PatientMessage::query()->toTriage()->oldest()->orderBy('id')->limit(self::BATCH)->get())
            ->additional(['meta' => ['red_flag_rules' => SafetyRuleResource::collection($redFlags)->resolve()]]);
    }

    public function triage(TriageTextRequest $request, PatientMessage $text, TriageText $triage): JsonResponse
    {
        abort_unless($text->direction === Direction::Inbound, 404);

        return response()->json($triage->handle(
            $text,
            $request->boolean('crisis'),
            $request->filled('rule') ? AgentEscalationRule::firstWhere('ulid', $request->input('rule')) : null,
            $request->input('summary'),
            $request->input('llm_model'),
        ));
    }
}
