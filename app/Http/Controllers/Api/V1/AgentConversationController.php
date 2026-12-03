<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ConversationStatus;
use App\Enums\Direction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\AddMessagesRequest;
use App\Http\Requests\Api\V1\EndConversationRequest;
use App\Http\Requests\Api\V1\StartConversationRequest;
use App\Http\Resources\Agent\ConversationResource;
use App\Http\Responses\ApiProblem;
use App\Models\AgentConversation;
use App\Models\OrganizationPhoneNumber;
use App\Support\BlindIndex;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * Pulse's side of a call or chat: it opens a conversation, adds what was said, and closes it with
 * the outcome. Everything is kept (encrypted) so the clinic can see what Pulse heard and did.
 * Only the hash of the caller's number is kept here; the number to call back comes with a handoff.
 */
class AgentConversationController extends Controller
{
    public function store(StartConversationRequest $request): JsonResponse
    {
        $input = $request->validated();
        $number = isset($input['clinic_number']) ? OrganizationPhoneNumber::firstWhere('number', BlindIndex::normalizePhone($input['clinic_number'])) : null;

        $conversation = AgentConversation::create([
            'channel' => $input['channel'],
            'direction' => $input['direction'] ?? Direction::Inbound->value,
            'caller_phone_hash' => isset($input['caller_phone']) ? BlindIndex::phone($input['caller_phone']) : null,
            'organization_phone_number_id' => $number?->id,
            'external_call_id' => $input['external_call_id'] ?? null,
            'caller_attestation' => $input['caller_attestation'] ?? null,
            'status' => ConversationStatus::Active,
            'llm_model' => $input['llm_model'],
        ]);

        return (new ConversationResource($conversation))->response()->setStatusCode(201);
    }

    public function messages(AddMessagesRequest $request, AgentConversation $conversation): Response
    {
        $this->ensureOpen($conversation);

        DB::transaction(fn () => collect($request->validated('messages'))->each(fn (array $turn) => $conversation->messages()->create($turn)));

        return response()->noContent();
    }

    /** Ending an ended conversation changes nothing and says so (safe to retry). */
    public function end(EndConversationRequest $request, AgentConversation $conversation): ConversationResource
    {
        if ($conversation->status !== ConversationStatus::Ended) {
            $conversation->update([...$request->validated(), 'status' => ConversationStatus::Ended, 'ended_at' => now()]);
        }

        return new ConversationResource($conversation);
    }

    private function ensureOpen(AgentConversation $conversation): void
    {
        if ($conversation->status === ConversationStatus::Ended) {
            throw new ApiProblem(409, 'conversation_ended', 'The conversation has ended.');
        }
    }
}
