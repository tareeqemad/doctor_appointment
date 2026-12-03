<?php

namespace App\Http\Middleware;

use App\Enums\Feature;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware 'feature:{code}': the route exists only for a clinic that has the feature
 * (clinic_has(): its plan, its specialties, its own exception). Others get a 404, as if it weren't there.
 */
class EnsureFeature
{
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        abort_unless(clinic_has(Feature::from($feature)), 404);

        return $next($request);
    }
}
