<?php

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * The last step of every sign-in (straight after the password, or after the two-step code): start
 * a fresh session and send the person home. A full page load, since the app has a different root
 * view (the Blade shell) than the sign-in pages.
 */
class CompleteSignIn
{
    public function handle(Request $request, User $user, bool $remember): Response
    {
        Auth::login($user, $remember);
        $request->session()->regenerate();

        $user->forceFill(['last_login_at' => now()])->save();

        // Platform staff without a clinic go to the console; clinic staff to their clinic (the 'tenant' middleware picks it).
        $home = $user->isPlatformStaff() && $user->clinics()->isEmpty() ? route('platform.dashboard') : route('dashboard');

        return Inertia::location(redirect()->intended($home)->getTargetUrl());
    }
}
