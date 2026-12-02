<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Someone signed in with a password another person handed them (a new clinic's first sign-in): before
 * anything else they choose their own, so only they ever know it. Signing out stays open.
 */
class RequireOwnPassword
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->is_password_temporary && ! $request->routeIs('password.choose', 'password.choose.store', 'logout')) {
            return to_route('password.choose');
        }

        return $next($request);
    }
}
