<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class AuthenticatedSessionController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('auth/Login');
    }

    /** A full page load into the app: the app has a different root view (the Blade shell) than sign-in. */
    public function store(LoginRequest $request): HttpResponse
    {
        $request->authenticate();
        $request->session()->regenerate();

        $user = $request->user();
        $user->forceFill(['last_login_at' => now()])->save();

        // Platform staff without a clinic go to the console; clinic staff to their clinic (the 'tenant' middleware picks it).
        $home = $user->isPlatformStaff() && $user->clinics()->isEmpty() ? route('platform.dashboard') : route('dashboard');

        return Inertia::location(redirect()->intended($home)->getTargetUrl());
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
