<?php

namespace App\Http\Middleware;

use App\Enums\TokenPurpose;
use App\Models\PatientAccessToken;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware 'patient-link:{purpose}': a private link texted to a patient (/v/{token} for a visit,
 * /t/{token} for texted times). The token's hash finds the clinic (through a database function, as
 * nobody is signed in); a revoked or expired link, or one made for another purpose, is gone. The link
 * itself is put on the request for the controller.
 */
class ResolvePatientLink extends ResolveOrganization
{
    public function handle(Request $request, Closure $next, string $purpose = TokenPurpose::AppointmentAction->value): Response
    {
        $hash = hash('sha256', (string) $request->route('token'));
        $organizationId = DB::selectOne('SELECT tenant_for_access_token(?) AS id', [$hash])?->id;
        abort_if($organizationId === null, 404);

        app(TenantContext::class)->enter($organizationId);
        $link = PatientAccessToken::with('appointment.provider', 'appointment.location', 'patient')->where('token_hash', $hash)->firstOrFail();
        abort_if($link->revoked_at !== null || $link->expires_at->isPast(), 404); // also checked here, on the app's clock
        abort_unless($link->purpose === TokenPurpose::from($purpose), 404);

        $request->attributes->set('patient_link', $link);

        return $next($request);
    }
}
