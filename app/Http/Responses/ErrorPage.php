<?php

namespace App\Http\Responses;

use App\Actions\Auth\SignOut;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * A screen's error as a page in Vistora's own style (resources/js/pages/errors/Show.vue: Pulse, the
 * sky, a kind sentence and a way back) instead of the framework's plain page:
 *
 *     404 not found · 403 not yours to open · 419 the page expired · 429 too many tries · 500 our fault · 503 updating
 *
 * A server error keeps the debug page while APP_DEBUG is on, so developers still see what broke. An
 * expired page inside the app (an Inertia visit) goes back with an error toast instead: a page that
 * was open too long shouldn't take the screen away, and signing out from one simply signs out. JSON
 * and the API keep their own errors (ApiError).
 */
final class ErrorPage
{
    /** The statuses that get the page. Others (422, 409…) are answers a screen already shows. */
    public const STATUSES = [403, 404, 419, 429, 500, 503];

    /** Paths a client opens from a text or the booking link: they have no sign-in to go back to. */
    private const CLIENT_PATHS = ['book/*', 'v/*', 't/*', 'f/*'];

    public static function response(Response $response, Request $request): Response
    {
        $status = $response->getStatusCode();
        if (! in_array($status, self::STATUSES, true) || $request->expectsJson() || $request->is('api/*')) {
            return $response;
        }
        if ($status >= 500 && config('app.debug')) {
            return $response;
        }
        // Sign out on a page left open past the session (its form token is stale): they wanted out, so out they go.
        if ($status === 419 && $request->routeIs('logout')) {
            app(SignOut::class)->handle($request);

            return redirect()->route('login');
        }
        if ($status === 419 && $request->header('X-Inertia')) {
            return back()->with('error', 'This page was open a long time, so it expired. Please try that again.');
        }

        return Inertia::render('errors/Show', [
            'status' => $status,
            'forClient' => $request->is(self::CLIENT_PATHS),
        ])
            ->rootView('guest')
            ->toResponse($request)
            ->setStatusCode($status)
            ->withHeaders(array_intersect_key($response->headers->all(), array_flip(['retry-after'])));
    }
}
