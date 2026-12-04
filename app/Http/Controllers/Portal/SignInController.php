<?php

namespace App\Http\Controllers\Portal;

use App\Actions\Portal\SignInToPortal;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\PortalSignInRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/** A client signs in to the portal with their password (or asks for a code: SignInCodeController), and out. */
class SignInController extends Controller
{
    public function create(Request $request): Response
    {
        return Inertia::render('portal/SignIn', [
            'email' => $request->session()->get('portal.code_email'),
            'signedOut' => $request->session()->get('portal.signed_out', false),
        ]);
    }

    public function store(PortalSignInRequest $request, SignInToPortal $signIn): RedirectResponse
    {
        return $signIn->handle($request, $request->authenticate());
    }

    /** Only the portal signs out: a staff member signed in in the same browser stays. */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('portal')->logout();
        $request->session()->forget(['portal.grant_id', 'portal.code_email', SignInToPortal::NEXT]);
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        return to_route('portal.login')->with('portal.signed_out', true);
    }
}
