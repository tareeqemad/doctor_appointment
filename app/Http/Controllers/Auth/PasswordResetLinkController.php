<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\SendPasswordResetLinkRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Password;
use Inertia\Inertia;
use Inertia\Response;

/** "Forgot password?": emails a link to set a new password (also how new staff are invited). */
class PasswordResetLinkController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('auth/ForgotPassword');
    }

    public function store(SendPasswordResetLinkRequest $request): RedirectResponse
    {
        Password::sendResetLink($request->only('email'));

        // The same answer whether or not the email has an account, so the form can't be used to find
        // staff emails. The page itself then says "check your inbox" (pages/auth/ForgotPassword.vue).
        return back();
    }
}
