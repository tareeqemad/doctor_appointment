<?php

namespace App\Actions\Agent;

use App\Enums\AgentTool;
use App\Enums\ToolCallStatus;
use App\Http\Responses\ApiError;
use App\Models\AgentConversation;
use App\Services\Pulse\ToolDenied;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Runs one of Pulse's tools in a conversation, the same way whether Pulse asked through the API (a
 * call) or from inside Vistora (a text): the arguments validated against the tool's own rules, and
 * every run logged (arguments and result encrypted) as ok, denied (a rule or the arguments said no)
 * or error. A failure is logged, then thrown for the caller to report.
 */
class RunAgentTool
{
    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function handle(AgentConversation $conversation, AgentTool $name, array $arguments, ?int $apiClientId, Request $request): array
    {
        $started = hrtime(true);
        $call = $conversation->toolCalls()->create(['api_client_id' => $apiClientId, 'tool_name' => $name, 'arguments' => $arguments]);

        try {
            $handler = $name->tool();
            $result = $handler->handle($conversation, Validator::make($arguments, $handler->rules())->validate());
        } catch (Throwable $failure) {
            $call->update([
                'status' => self::isDenial($failure) ? ToolCallStatus::Denied : ToolCallStatus::Error,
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

        return $result;
    }

    /** A rule or the arguments said no: Pulse tells the patient, nothing broke. */
    public static function isDenial(Throwable $failure): bool
    {
        return $failure instanceof ToolDenied || $failure instanceof ValidationException;
    }
}
