<?php

namespace App\Actions\Portal;

use App\Models\PatientAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * The last step of every portal sign-in (a password, a code, or a new account from an invitation): a fresh
 * session id, the time kept, and on to where they were going (an invitation to accept) or their home.
 * Only the portal guard changes: a staff member signed in in the same browser stays signed in.
 */
class SignInToPortal
{
    /** Where to go after signing in (an invitation an existing account accepts), kept apart from the staff side's "intended". */
    public const NEXT = 'portal.next';

    public function handle(Request $request, PatientAccount $account): RedirectResponse
    {
        Auth::guard('portal')->login($account);
        $request->session()->regenerate();
        $account->forceFill(['last_login_at' => now()])->save();

        return redirect()->to($request->session()->pull(self::NEXT, route('portal.home')));
    }
}
