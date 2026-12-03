<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Auth\SignOut;
use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\UnlockScreenRequest;
use App\Support\Auth\ScreenLock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * The lock screen (ScreenLock). The browser locks it after `session.lock_after` idle minutes and
 * covers the page it was on (components/auth/ScreenLock.vue), so unsaved work waits under it; a page
 * opened while locked shows the lock screen on its own (pages/auth/Locked.vue). Both unlock here, with
 * the password. After MAX_TRIES wrong ones the person is signed out: then it takes the whole sign-in,
 * two-step code included.
 */
class ScreenLockController extends Controller
{
    public const MAX_TRIES = 5;

    public function __construct(private ScreenLock $screenLock) {}

    public function show(Request $request): Response
    {
        if (! $this->screenLock->isLocked($request)) {
            return redirect($this->screenLock->pagePutAside($request));
        }

        return Inertia::render('auth/Locked', [
            'name' => $request->user()->name,
            'email' => $request->user()->email,
        ])->toResponse($request);
    }

    /** The browser saw no one for `session.lock_after` minutes. */
    public function store(Request $request): Response
    {
        $this->screenLock->lock($request);

        return response()->noContent();
    }

    /** The right password opens it (where they were); the wrong one MAX_TRIES times signs them out. */
    public function unlock(UnlockScreenRequest $request, RecordAuditEvent $recordAuditEvent, SignOut $signOut): JsonResponse
    {
        $user = $request->user();
        $tries = 'screen-unlock:'.$user->id;

        if (! Hash::check($request->validated('password'), $user->password)) {
            RateLimiter::hit($tries, 3600);
            $recordAuditEvent->handle(AuditAction::LoginFailed, $user, ['email' => $user->email, 'where' => 'lock screen']);

            $left = self::MAX_TRIES - RateLimiter::attempts($tries);
            if ($left <= 0) {
                RateLimiter::clear($tries);
                $recordAuditEvent->handle(AuditAction::Lockout, $user, ['email' => $user->email, 'where' => 'lock screen']);
                $signOut->handle($request, SignOut::TOO_MANY_TRIES);

                return response()->json(['to' => route('login'), 'signedOut' => true]);
            }

            throw ValidationException::withMessages([
                'password' => $left === 1
                    ? "That password isn't right. One more wrong try signs you out."
                    : "That password isn't right. You have {$left} more ".Str::plural('try', $left).'.',
            ]);
        }

        RateLimiter::clear($tries);
        $this->screenLock->unlock($request);

        return response()->json(['to' => $this->screenLock->pagePutAside($request), 'signedOut' => false]);
    }
}
