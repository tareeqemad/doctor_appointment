<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\CompleteSignIn;
use App\Actions\Auth\SignOut;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\TwoFactorService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class AuthenticatedSessionController extends Controller
{
    /** `signedOut`: why they were just signed out (SignOut), so Pulse can say goodbye or explain. */
    public function create(Request $request): Response
    {
        return Inertia::render('auth/Login', [
            'signedOut' => $request->session()->get('signed_out'),
        ]);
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

    /** A whole page load to the sign-in page: nothing of the app (its menu, its names) stays on screen. */
    public function destroy(Request $request, SignOut $signOut): HttpResponse
    {
        $signOut->handle($request);

        return Inertia::location(route('login'));
    }
}
