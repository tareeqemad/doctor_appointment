<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AgentTool;
use App\Enums\ConversationStatus;
use App\Enums\ToolCallStatus;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiError;
use App\Http\Responses\ApiProblem;
use App\Models\AgentConversation;
use App\Models\ApiClient;
use App\Services\Pulse\ToolDenied;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Pulse's tools. GET /tools lists them with their argument schemas (what Pulse's model is given);
 * POST /conversations/{id}/tools/{tool} runs one. Every run is logged (arguments and result
 * encrypted) with its outcome: ok, denied (a rule or the arguments said no) or error. Errors are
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

    public function run(Request $request, AgentConversation $conversation, string $tool): JsonResponse
    {
        $name = AgentTool::tryFrom($tool) ?? throw new ApiProblem(404, 'unknown_tool', "There is no tool '{$tool}'. GET /api/v1/agent/tools lists them.");
        if ($conversation->status === ConversationStatus::Ended) {
            throw new ApiProblem(409, 'conversation_ended', 'The conversation has ended.');
        }

        /** @var ApiClient $client */
        $client = $request->attributes->get('api_client');
        $arguments = $request->json()->all();
        $started = hrtime(true);
        $call = $conversation->toolCalls()->create(['api_client_id' => $client->id, 'tool_name' => $name, 'arguments' => $arguments]);

        try {
            $handler = $name->tool();
            $result = $handler->handle($conversation, Validator::make($arguments, $handler->rules())->validate());
        } catch (Throwable $failure) {
            $call->update([
                'status' => $failure instanceof ToolDenied || $failure instanceof ValidationException ? ToolCallStatus::Denied : ToolCallStatus::Error,
                'result' => ['error' => ApiError::payload($failure, $request)],
                'duration_ms' => intdiv(hrtime(true) - $started, 1_000_000),
            ]);

            throw $failure;
        }

        $call->update([
            'status' => ToolCallStatus::Ok,
            'result' => $result,
            'appointment_id' => isset($result['appointment']) ? $conversation->appointments()->where('ulid', $result['appointment'])->value('id') : null,
            'duration_ms' => intdiv(hrtime(true) - $started, 1_000_000),
        ]);

        return response()->json(['data' => $result]);
    }
}
