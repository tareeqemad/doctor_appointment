<?php

namespace App\Http\Controllers\Portal;

use App\Actions\Portal\CheckPortalCode;
use App\Actions\Portal\SendPortalCode;
use App\Actions\Portal\SignInToPortal;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\CheckPortalCodeRequest;
use App\Http\Requests\Portal\SendPortalCodeRequest;
use Illuminate\Auth\Events\Failed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Email me a code": the address is asked for (or taken from the sign-in page), a code is sent if it has
 * an account (the page says the same either way), and the code typed signs them in.
 */
class SignInCodeController extends Controller
{
    private const EMAIL = 'portal.code_email';

    public function store(SendPortalCodeRequest $request, SendPortalCode $sendCode): RedirectResponse
    {
        $sendCode->handle($request->validated('email'));
        $request->session()->put(self::EMAIL, $request->validated('email'));

        return to_route('portal.code');
    }

    public function show(Request $request): Response|RedirectResponse
    {
        $email = $request->session()->get(self::EMAIL);
        if ($email === null) {
            return to_route('portal.login');
        }

        return Inertia::render('portal/Code', ['email' => $email, 'minutes' => SendPortalCode::CODE_MINUTES]);
    }

    public function check(CheckPortalCodeRequest $request, CheckPortalCode $checkCode, SignInToPortal $signIn): RedirectResponse
    {
        $email = (string) $request->session()->get(self::EMAIL);
        $account = $checkCode->handle($email, $request->validated('code'));
        if ($account === null) {
            event(new Failed('portal', null, ['email' => $email]));

            return back()->withErrors(['code' => 'That code isn’t right, or it has expired. Check the latest email, or send a new code.']);
        }

        $request->session()->forget(self::EMAIL);

        return $signIn->handle($request, $account);
    }
}
