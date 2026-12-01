<?php

namespace App\Http\Middleware;

use App\Enums\AgentTool;
use App\Http\Responses\ApiProblem;
use App\Models\ApiClient;
use App\Models\ApiIdempotencyKey;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware 'idempotent': a request that changes data must carry an Idempotency-Key, and the
 * same key never acts twice. The key is reserved before the work starts (a unique row), so two copies
 * racing each other can't both run:
 *
 *  - new key            → reserve it, do the work, keep the answer (a server error frees the key, so a retry can succeed)
 *  - same key, same request, answered     → the kept answer again (Idempotent-Replayed: true)
 *  - same key, same request, still running → 409 request_in_progress, retry in a moment
 *    (a reservation left by a request that died is taken over after IN_PROGRESS_SECONDS)
 *  - same key, another request            → 422 idempotency_key_reused
 *
 * Keys last KEEP_HOURS; read-only tools pass straight through.
 */
class EnforceIdempotency
{
    public const KEEP_HOURS = 24;

    public const IN_PROGRESS_SECONDS = 60;

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->changesData($request)) {
            return $next($request);
        }

        $key = (string) $request->header('Idempotency-Key');
        if (! preg_match('/^[\x21-\x7E]{8,100}$/', $key)) {
            throw new ApiProblem(428, 'idempotency_key_required', 'Send an Idempotency-Key header (8 to 100 visible characters, a new one per action, the same one on a retry).');
        }

        /** @var ApiClient $client */
        $client = $request->attributes->get('api_client');
        $fingerprint = $this->fingerprint($request);

        if (($earlier = $this->reserve($client, $key, $fingerprint)) !== null) {
            return $earlier;
        }

        $response = $next($request);

        $reservation = ApiIdempotencyKey::where('api_client_id', $client->id)->where('idempotency_key', $key);
        if ($response->getStatusCode() >= 500) {
            $reservation->delete();
        } else {
            $reservation->first()?->update(['response_status' => $response->getStatusCode(), 'response_body' => json_decode((string) $response->getContent(), true)]);
        }

        return $response;
    }

    /** Reserve the key, or answer from the earlier request that holds it. */
    private function reserve(ApiClient $client, string $key, string $fingerprint): ?JsonResponse
    {
        ApiIdempotencyKey::where('api_client_id', $client->id)->where('idempotency_key', $key)->where('expires_at', '<=', now())->delete();

        $reserved = DB::table('api_idempotency_keys')->insertOrIgnore([
            'organization_id' => $client->organization_id,
            'api_client_id' => $client->id,
            'idempotency_key' => $key,
            'request_hash' => $fingerprint,
            'expires_at' => now()->addHours(self::KEEP_HOURS),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        if ($reserved === 1) {
            return null;
        }

        $earlier = ApiIdempotencyKey::where('api_client_id', $client->id)->where('idempotency_key', $key)->firstOrFail();

        if ($earlier->request_hash !== $fingerprint) {
            throw new ApiProblem(422, 'idempotency_key_reused', 'This Idempotency-Key was already used for a different request. Use a new key for a new action.');
        }

        if ($earlier->response_status === null) {
            $abandoned = ApiIdempotencyKey::whereKey($earlier->id)->whereNull('response_status')
                ->where('updated_at', '<', now()->subSeconds(self::IN_PROGRESS_SECONDS))
                ->update(['updated_at' => now()]);
            if ($abandoned === 1) {
                return null;   // the request that reserved it died: this retry does the work
            }

            throw new ApiProblem(409, 'request_in_progress', 'The same request is still being worked on. Retry in a moment with the same key.', ['Retry-After' => '2']);
        }

        return new JsonResponse($earlier->response_body, $earlier->response_status, ['Idempotent-Replayed' => 'true']);
    }

    /** Method, path and body (keys sorted), so the same request always gives the same fingerprint. */
    private function fingerprint(Request $request): string
    {
        $body = $request->json()->all();
        $sort = function (array $value) use (&$sort): array {
            ksort($value);

            return array_map(fn ($item) => is_array($item) ? $sort($item) : $item, $value);
        };

        return hash('sha256', $request->method().' '.$request->path().' '.json_encode($sort($body)));
    }

    private function changesData(Request $request): bool
    {
        $tool = $request->route('tool');

        return $tool === null || (AgentTool::tryFrom($tool)?->tool()->changesData() ?? false);
    }
}
