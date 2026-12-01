<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Channel;
use App\Enums\ConversationOutcome;
use App\Enums\ConversationStatus;
use App\Enums\Direction;
use App\Enums\Speaker;
use App\Http\Controllers\Controller;
use App\Models\AgentConversation;
use App\Models\ClinicPhoneNumber;
use App\Support\BlindIndex;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Pulse's side of a call or chat: it opens a conversation, adds what was said, and closes it with
 * the outcome. Everything is kept (encrypted) so the clinic can see what Pulse heard and did.
 */
class AgentConversationController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $input = $request->validate([
            'channel' => ['required', Rule::in([Channel::Voice->value, Channel::Sms->value, Channel::Web->value])],
            'direction' => ['nullable', Rule::enum(Direction::class)],
            'caller_phone' => ['nullable', 'string', 'max:20'],
            'clinic_number' => ['nullable', 'string', 'max:20'],
            'external_call_id' => ['nullable', 'string', 'max:100'],
            'llm_model' => ['required', 'string', 'max:100'],
        ]);

        $number = isset($input['clinic_number']) ? ClinicPhoneNumber::firstWhere('number', BlindIndex::normalizePhone($input['clinic_number'])) : null;

        $conversation = AgentConversation::create([
            'channel' => $input['channel'],
            'direction' => $input['direction'] ?? Direction::Inbound->value,
            'caller_phone_hash' => isset($input['caller_phone']) ? BlindIndex::phone($input['caller_phone']) : null,
            'clinic_phone_number_id' => $number?->id,
            'external_call_id' => $input['external_call_id'] ?? null,
            'status' => ConversationStatus::Active,
            'llm_model' => $input['llm_model'],
        ]);

        return response()->json(['conversation' => $conversation->ulid], 201);
    }

    public function message(Request $request, AgentConversation $conversation): Response
    {
        $input = $request->validate([
            'speaker' => ['required', Rule::in([Speaker::Patient->value, Speaker::Agent->value])],
            'content' => ['required', 'string', 'max:5000'],
        ]);
        abort_if($conversation->status === ConversationStatus::Ended, 409, 'The conversation has ended.');

        $conversation->messages()->create($input);

        return response()->noContent();
    }

    public function end(Request $request, AgentConversation $conversation): JsonResponse
    {
        $input = $request->validate([
            'outcome' => ['required', Rule::enum(ConversationOutcome::class)],
            'summary' => ['nullable', 'string', 'max:2000'],
            'cost_cents' => ['nullable', 'integer', 'min:0'],
        ]);

        $conversation->update([...$input, 'status' => ConversationStatus::Ended, 'ended_at' => now()]);

        return response()->json(['conversation' => $conversation->ulid, 'status' => 'ended']);
    }
}
