<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** "Forgot password?": emails a link to set a new password (also how new staff are invited). */
class PasswordResetLinkController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('auth/ForgotPassword');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        Password::sendResetLink(['email' => Str::lower(trim($request->input('email')))]);

        // Same answer whether or not the email has an account, so the form can't be used to find staff emails.
        return back()->with('success', 'If that email has an account, a link to set a new password is on its way.');
    }
}
