<?php

namespace App\Http\Middleware;

use App\Enums\Feature;
use App\Models\PatientAccessGrant;
use App\Models\PatientAccount;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware 'portal' (after auth:portal): the clinic and the chart a signed-in client works in.
 *
 * The grant chosen in the session, if the account still has it (active, at an active clinic: asked of the
 * database on every request, so a clinic that turns access off ends it at once); otherwise its only one;
 * otherwise they choose. The clinic is entered for Eloquent and RLS, and the grant (with its chart) is put
 * on the request for the controller: a client only ever reaches their own chart.
 */
class ResolvePortalClinic extends ResolveOrganization
{
    public const SESSION_KEY = 'portal.grant_id';

    public function handle(Request $request, Closure $next): Response
    {
        /** @var PatientAccount $account */
        $account = $request->user('portal');
        $grants = $account->clinics()->keyBy('patient_access_grant_id');
        $grantId = $request->session()->get(self::SESSION_KEY);

        if (! $grants->has($grantId)) {
            if ($grants->isEmpty()) {
                return redirect()->route('portal.none');
            }
            if ($grants->count() > 1) {
                return redirect()->route('portal.clinics');
            }
            $grantId = $grants->keys()->first();
            $request->session()->put(self::SESSION_KEY, $grantId);
        }

        app(TenantContext::class)->enter($grants[$grantId]->organization_id);
        abort_unless(clinic_has(Feature::ClientPortal), 404);

        $grant = PatientAccessGrant::with('patient')->findOrFail($grantId);
        $request->attributes->set('portal_grant', $grant);

        return $next($request);
    }
}
