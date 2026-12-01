<?php

namespace App\Http\Middleware;

use App\Models\PatientAccessToken;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware 'patient-link': a private link texted to a patient (/v/{token}). The token's hash
 * finds the clinic (through a database function, as nobody is signed in); a revoked or expired link
 * is gone. The link itself is put on the request for the controller.
 */
class ResolvePatientLink extends ResolveOrganization
{
    public function handle(Request $request, Closure $next): Response
    {
        $hash = hash('sha256', (string) $request->route('token'));
        $organizationId = DB::selectOne('SELECT tenant_for_access_token(?) AS id', [$hash])?->id;
        abort_if($organizationId === null, 404);

        app(TenantContext::class)->enter($organizationId);
        $link = PatientAccessToken::with('appointment.provider', 'appointment.location', 'patient')->where('token_hash', $hash)->firstOrFail();
        abort_if($link->revoked_at !== null || $link->expires_at->isPast(), 404); // also checked here, on the app's clock

        $request->attributes->set('patient_link', $link);

        return $next($request);
    }
}
