<?php

namespace App\Http\Middleware;

use App\Support\Auth\ScreenLock;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Nothing in the app opens while the screen is locked (ScreenLock): a page goes to the lock screen,
 * a JSON call gets 423. A session left idle for `session.lock_after` minutes locks here even when
 * the browser didn't (asleep, closed, no script). A refresh a page asks for on its own (an Inertia
 * partial reload: a progress bar, an inbox count) is not someone using the app.
 */
class EnsureScreenUnlocked
{
    public function __construct(private ScreenLock $screenLock) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->screenLock->isLocked($request) && $this->screenLock->wasLeftIdle($request)) {
            $this->screenLock->lock($request);
        }

        if ($this->screenLock->isLocked($request)) {
            return $this->lockedResponse($request);
        }

        if (! $request->hasHeader('X-Inertia-Partial-Data')) {
            $this->screenLock->noteActivity($request);
        }

        return $next($request);
    }

    private function lockedResponse(Request $request): Response
    {
        // a whole page load: the lock screen has no app shell (the menu shows counts and names)
        if ($request->hasHeader('X-Inertia')) {
            return Inertia::location(route('screen.locked'));
        }
        if ($request->expectsJson()) {
            return response()->json(['message' => 'Your screen is locked.', 'locked' => true], Response::HTTP_LOCKED);
        }
        if ($request->isMethod('GET')) {
            $this->screenLock->rememberPage($request);
        }

        return to_route('screen.locked');
    }
}
