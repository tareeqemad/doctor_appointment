<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AgentTool;
use App\Enums\ConversationStatus;
use App\Enums\ToolCallStatus;
use App\Http\Controllers\Controller;
use App\Models\AgentConversation;
use App\Models\ApiClient;
use App\Models\ApiIdempotencyKey;
use App\Services\Pulse\PulseToolbox;
use App\Services\Pulse\ToolDenied;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * POST /api/v1/agent/conversations/{conversation}/tools/{tool}: Pulse asks Vistora to do one thing.
 * Every call is logged (arguments and result encrypted) with its outcome: ok, denied (a rule said no;
 * Pulse tells the caller) or error. A write sent twice with the same Idempotency-Key gets the first
 * answer back instead of doing it again (a retried request never books twice).
 */
class AgentToolController extends Controller
{
    /** Tools that change something, and so honour Idempotency-Key. */
    private const WRITES = [AgentTool::HoldSlot, AgentTool::Book, AgentTool::Cancel, AgentTool::Reschedule, AgentTool::Handoff];

    public function __invoke(Request $request, AgentConversation $conversation, string $tool, PulseToolbox $toolbox): JsonResponse
    {
        $tool = AgentTool::tryFrom($tool) ?? abort(404, 'Unknown tool.');
        abort_if($conversation->status === ConversationStatus::Ended, 409, 'The conversation has ended.');

        /** @var ApiClient $client */
        $client = $request->attributes->get('api_client');
        $arguments = $request->json()->all();
        $key = in_array($tool, self::WRITES, true) ? $request->header('Idempotency-Key') : null;

        if ($key !== null && ($replay = $this->replay($client, $key, $tool, $arguments))) {
            return $replay;
        }

        $started = hrtime(true);
        $call = $conversation->toolCalls()->create(['api_client_id' => $client->id, 'tool_name' => $tool, 'arguments' => $arguments]);

        try {
            $result = $toolbox->run($tool, $conversation, $arguments);
            [$status, $body, $http] = [ToolCallStatus::Ok, ['ok' => true, 'result' => $result], 200];
        } catch (ToolDenied $denied) {
            [$status, $body, $http] = [ToolCallStatus::Denied, ['ok' => false, 'error' => ['code' => $denied->reason, 'message' => $denied->getMessage()]], 422];
        } catch (ValidationException $refused) {
            [$status, $body, $http] = [ToolCallStatus::Denied, ['ok' => false, 'error' => ['code' => 'not_available', 'message' => collect($refused->errors())->flatten()->first()]], 422];
        } catch (Throwable $failure) {
            report($failure);
            [$status, $body, $http] = [ToolCallStatus::Error, ['ok' => false, 'error' => ['code' => 'error', 'message' => 'Something went wrong. Apologise and offer a callback (handoff, reason tool_error).']], 500];
        }

        $call->update([
            'status' => $status,
            'result' => $body,
            'appointment_id' => isset($body['result']['appointment']) ? $conversation->appointments()->where('ulid', $body['result']['appointment'])->value('id') : null,
            'duration_ms' => intdiv(hrtime(true) - $started, 1_000_000),
        ]);

        if ($key !== null) {
            ApiIdempotencyKey::create([
                'api_client_id' => $client->id, 'idempotency_key' => $key, 'request_hash' => $this->fingerprint($tool, $arguments),
                'response_status' => $http, 'response_body' => json_encode($body), 'expires_at' => now()->addDay(),
            ]);
        }

        return response()->json($body, $http);
    }

    /** The stored answer for a key already used, or a 409 when the key came with a different request. */
    private function replay(ApiClient $client, string $key, AgentTool $tool, array $arguments): ?JsonResponse
    {
        $seen = ApiIdempotencyKey::where('api_client_id', $client->id)->where('idempotency_key', $key)->where('expires_at', '>', now())->first();

        return match (true) {
            $seen === null => null,
            $seen->request_hash !== $this->fingerprint($tool, $arguments) => response()->json(['ok' => false, 'error' => ['code' => 'key_reused', 'message' => 'This Idempotency-Key was used for a different request.']], 409),
            default => response()->json(json_decode($seen->response_body, true), $seen->response_status),
        };
    }

    private function fingerprint(AgentTool $tool, array $arguments): string
    {
        return hash('sha256', $tool->value.json_encode($arguments));
    }
}
