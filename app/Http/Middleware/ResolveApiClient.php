<?php

namespace App\Http\Middleware;

use App\Models\ApiClient;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware 'api-client': a machine client of one clinic (Pulse), by its bearer token. The
 * token's hash finds the clinic through a database function (RLS); the client must be active and
 * hold the scope the route asks for ('api-client:agent').
 */
class ResolveApiClient extends ResolveOrganization
{
    public function handle(Request $request, Closure $next, string $scope = 'agent'): Response
    {
        $token = (string) $request->bearerToken();
        $hash = hash('sha256', $token);
        $organizationId = $token === '' ? null : DB::selectOne('SELECT tenant_for_api_token(?) AS id', [$hash])?->id;
        abort_if($organizationId === null, 401, 'Unknown or inactive API token.');

        app(TenantContext::class)->enter($organizationId);
        $client = ApiClient::where('token_hash', $hash)->firstOrFail();
        abort_unless(in_array($scope, $client->scopes, true), 403, "This token has no '{$scope}' scope.");

        // Recorded at most once a minute: knowing a token is in use doesn't need a write per request.
        if ($client->last_used_at === null || $client->last_used_at->lt(now()->subMinute())) {
            $client->forceFill(['last_used_at' => now()])->saveQuietly();
        }
        $request->attributes->set('api_client', $client);

        return $next($request);
    }
}
