<?php

namespace App\Http\Middleware;

use App\Support\Database\CorePkg;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware 'platform': only active platform staff reach the platform console, and the
 * console's queries run on its own database connection (it works across clinics, so RLS doesn't
 * apply to it; see config/database.php 'platform').
 */
class EnsurePlatformStaff
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->isPlatformStaff(), 403);

        if ($connection = config('database.platform')) {
            DB::setDefaultConnection($connection);
            CorePkg::actAs($request->user()->id);   // the platform connection stamps authors too
        }

        return $next($request);
    }
}
