<?php

namespace App\Http\Middleware;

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
        }

        return $next($request);
    }
}
