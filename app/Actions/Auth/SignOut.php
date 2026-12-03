<?php

namespace App\Actions\Auth;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Ends the sign-in: the user, the session and its form token go, and the "Keep me signed in" cookie
 * stops working (Laravel gives the account a new remember token). The sign-in page then says why
 * (pages/auth/Login.vue `signedOut`).
 */
class SignOut
{
    /** They signed out themselves. */
    public const BY_CHOICE = 'you';

    /** Too many wrong passwords on the lock screen. */
    public const TOO_MANY_TRIES = 'tries';

    public function handle(Request $request, string $reason = self::BY_CHOICE): void
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->session()->flash('signed_out', $reason);
    }
}
