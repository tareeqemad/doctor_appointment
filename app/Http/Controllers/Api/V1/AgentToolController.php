<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Agent\RunAgentTool;
use App\Enums\AgentTool;
use App\Enums\ConversationStatus;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiProblem;
use App\Models\AgentConversation;
use App\Models\ApiClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pulse's tools. GET /tools lists them with their argument schemas (what Pulse's model is given);
 * POST /conversations/{id}/tools/{tool} runs one (RunAgentTool: validated and logged). Errors are
 * rendered by ApiError; retries of writes are handled by EnforceIdempotency before this runs.
 */
class AgentToolController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => collect(AgentTool::cases())->map(fn (AgentTool $name) => [
            'name' => $name->value,
            'description' => $name->tool()->description(),
            'changes_data' => $name->tool()->changesData(),
            'input_schema' => $name->tool()->inputSchema(),
        ])->all()]);
    }

    public function run(Request $request, AgentConversation $conversation, string $tool, RunAgentTool $runTool): JsonResponse
    {
        $name = AgentTool::tryFrom($tool) ?? throw new ApiProblem(404, 'unknown_tool', "There is no tool '{$tool}'. GET /api/v1/agent/tools lists them.");
        if ($conversation->status === ConversationStatus::Ended) {
            throw new ApiProblem(409, 'conversation_ended', 'The conversation has ended.');
        }

        /** @var ApiClient $client */
        $client = $request->attributes->get('api_client');

        return response()->json(['data' => $runTool->handle($conversation, $name, $request->json()->all(), $client->id, $request)]);
    }
}
