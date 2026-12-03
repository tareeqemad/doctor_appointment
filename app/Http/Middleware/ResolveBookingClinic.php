<?php

namespace App\Http\Middleware;

use App\Support\Database\CorePkg;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware 'booking': the clinic of a public booking page, from its ulid in the URL. Nobody is
 * signed in, so the clinic is found through a database function made for this (RLS hides the
 * organizations table until a clinic is set); a suspended clinic has no page.
 */
class ResolveBookingClinic extends ResolveOrganization
{
    public function handle(Request $request, Closure $next): Response
    {
        $organizationId = CorePkg::tenantForBookingPage((string) $request->route('clinic'));
        abort_if($organizationId === null, 404);

        app(TenantContext::class)->enter($organizationId);

        return $next($request);
    }
}
