<?php

namespace App\Support\Auth;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;

/**
 * The lock screen, kept in the session: after `session.lock_after` idle minutes (or when the browser
 * says so: resources/js/components/auth/ScreenLock.vue) nothing in the app opens until the person
 * types their password again (ScreenLockController). The browser covers the page; the server is what
 * holds it shut, so a page reloaded or opened in a new tab is locked too (EnsureScreenUnlocked).
 *
 * "Keep me signed in" must not open a locked screen: its cookie is set aside while locked and given
 * back on unlock. If the session ends meanwhile (`session.lifetime`), the cookie is gone with it.
 */
class ScreenLock
{
    private const LOCKED = 'screen_lock.locked';

    private const LAST_ACTIVE = 'screen_lock.last_active';

    private const RETURN_TO = 'screen_lock.return_to';

    private const REMEMBER_COOKIE = 'screen_lock.remember_cookie';

    public function __construct(private RecordAuditEvent $recordAuditEvent) {}

    public static function idleMinutes(): int
    {
        return (int) config('session.lock_after');
    }

    public function isLocked(Request $request): bool
    {
        return (bool) $request->session()->get(self::LOCKED, false);
    }

    /** No one has used the app in this session for `session.lock_after` minutes (0: the screen never locks). */
    public function wasLeftIdle(Request $request): bool
    {
        $lastActive = $request->session()->get(self::LAST_ACTIVE);

        return self::idleMinutes() > 0 && $lastActive !== null && now()->getTimestamp() - $lastActive >= self::idleMinutes() * 60;
    }

    public function noteActivity(Request $request): void
    {
        $request->session()->put(self::LAST_ACTIVE, now()->getTimestamp());
    }

    public function lock(Request $request): void
    {
        if ($this->isLocked($request)) {
            return;
        }

        $request->session()->put(self::LOCKED, true);

        $rememberCookie = Auth::guard('web')->getRecallerName();
        if ($request->cookies->has($rememberCookie)) {
            $request->session()->put(self::REMEMBER_COOKIE, $request->cookies->get($rememberCookie));
            Cookie::queue(Cookie::forget($rememberCookie));
        }

        $this->recordAuditEvent->handle(AuditAction::SessionLocked, $request->user());
    }

    public function unlock(Request $request): void
    {
        $request->session()->forget(self::LOCKED);
        $this->noteActivity($request);

        if ($remembered = $request->session()->pull(self::REMEMBER_COOKIE)) {
            Cookie::queue(Auth::guard('web')->getRecallerName(), $remembered, (int) config('auth.guards.web.remember'));
        }

        $this->recordAuditEvent->handle(AuditAction::SessionUnlocked, $request->user());
    }

    /** The page they asked for while locked: they land on it after unlocking. */
    public function rememberPage(Request $request): void
    {
        $request->session()->put(self::RETURN_TO, $request->fullUrl());
    }

    public function pagePutAside(Request $request): string
    {
        return $request->session()->pull(self::RETURN_TO, route('dashboard'));
    }
}
