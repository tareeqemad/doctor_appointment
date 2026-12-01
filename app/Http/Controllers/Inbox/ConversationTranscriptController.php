<?php

namespace App\Http\Controllers\Inbox;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Models\AgentConversation;
use App\Models\AgentMessage;
use Illuminate\Http\JsonResponse;

/** What was said in a Pulse conversation (JSON for the inbox); opening it is audited. */
class ConversationTranscriptController extends Controller
{
    public function __invoke(AgentConversation $conversation, RecordAuditEvent $recordAuditEvent): JsonResponse
    {
        $recordAuditEvent->handle(AuditAction::View, $conversation);
        $conversation->load('messages');

        return response()->json([
            'started' => $conversation->created_at->diffForHumans(),
            'channel' => $conversation->channel->value,
            'summary' => $conversation->summary,
            'messages' => $conversation->messages->map(fn (AgentMessage $message) => [
                'speaker' => $message->speaker->value,
                'content' => $message->content,
            ]),
        ]);
    }
}
