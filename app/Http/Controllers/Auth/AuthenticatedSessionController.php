<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\CompleteSignIn;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\TwoFactorService;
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

    /** The password is right: sign in, or first ask for the two-step code (unless this device is trusted). */
    public function store(LoginRequest $request, TwoFactorService $twoFactor, CompleteSignIn $completeSignIn): HttpResponse
    {
        $user = $request->authenticate();

        if ($user->hasTwoFactor() && ! $twoFactor->trusts($request, $user)) {
            $twoFactor->awaitCode($request, $user, $request->boolean('remember'));

            return to_route('two-factor.challenge');
        }

        return $completeSignIn->handle($request, $user, $request->boolean('remember'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
