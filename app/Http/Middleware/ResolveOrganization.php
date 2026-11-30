<?php

namespace App\Http\Middleware;

use App\Models\Organization;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks the organization for this request.
 *
 * TEMPORARY until login exists: the organization in the session, otherwise the only
 * organization when there is exactly one (local development). Login will replace this
 * with the signed-in user's chosen organization and also set Postgres RLS per transaction.
 */
class ResolveOrganization
{
    /** Routes that run before a clinic is known (signing in and out). */
    private const WITHOUT_ORGANIZATION = ['login', 'login.store', 'logout'];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs(self::WITHOUT_ORGANIZATION)) {
            return $next($request);
        }

        $organizationId = $request->session()->get('organization_id');

        if ($organizationId === null && Organization::count() === 1) {
            $organizationId = Organization::value('id');
        }

        // Never run a web request without an organization: every tenant query depends on it.
        abort_if($organizationId === null, 403, 'Choose a clinic first.');

        app(TenantContext::class)->organizationId = $organizationId;

        return $next($request);
    }
}
