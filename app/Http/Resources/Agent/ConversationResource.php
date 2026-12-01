<?php

namespace App\Http\Resources\Agent;

use App\Models\AgentConversation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A conversation as Pulse sees it (no transcript: Pulse already has it).
 *
 * @mixin AgentConversation
 */
class ConversationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'status' => $this->status->value,
            'channel' => $this->channel->value,
            'direction' => $this->direction->value,
            'outcome' => $this->outcome?->value,
            'started_at' => $this->created_at->toIso8601String(),
            'ended_at' => $this->ended_at?->toIso8601String(),
        ];
    }
}
