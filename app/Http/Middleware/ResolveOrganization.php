<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\RowLevelSecurity;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware 'tenant': the clinic this request works in.
 *
 * The clinic chosen in the session, if the signed-in user still belongs to it; otherwise their only
 * clinic; otherwise they choose one. It is set for Eloquent (TenantContext) and for Postgres RLS.
 */
class ResolveOrganization
{
    public function handle(Request $request, Closure $next): Response
    {
        $clinicIds = $request->user()->clinics()->pluck('organization_id');
        $organizationId = $request->session()->get('organization_id');

        if (! $clinicIds->contains($organizationId)) {
            if ($clinicIds->isEmpty()) {
                abort_unless($request->user()->isPlatformStaff(), 403, 'Your account has no active clinic. Ask your clinic admin for access.');

                return redirect()->route('platform.dashboard');
            }

            if ($clinicIds->count() > 1) {
                return redirect()->route('clinics.choose');
            }

            $organizationId = $clinicIds->first();
            $request->session()->put('organization_id', $organizationId);
        }

        app(TenantContext::class)->organizationId = $organizationId;
        DB::select('SELECT set_config(?, ?, false)', [RowLevelSecurity::SETTING, (string) $organizationId]);

        return $next($request);
    }

    /**
     * Clear the clinic once the response is sent, so a connection that outlives the request
     * (Octane, persistent connections) never carries it into the next one. Empty = no rows.
     * Inside an open transaction (a test) the rollback undoes the setting anyway.
     */
    public function terminate(): void
    {
        if (DB::transactionLevel() > 0) {
            return;
        }

        DB::select('SELECT set_config(?, ?, false)', [RowLevelSecurity::SETTING, '']);
    }
}
