<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The page the emailed link opens: choose a new password (or the first one, for an invited user). */
class NewPasswordController extends Controller
{
    public function create(Request $request, string $token): Response
    {
        return Inertia::render('auth/ResetPassword', [
            'token' => $token,
            'email' => (string) $request->query('email'),
            'invited' => $request->boolean('invited'),   // a clinic's invitation: their first password
        ]);
    }

    /** The password chosen here is their own, so a temporary one they were handed is done with too. */
    public function store(ResetPasswordRequest $request): RedirectResponse
    {
        $status = Password::broker($request->boolean('invited') ? 'invites' : null)->reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            fn (User $user, string $password) => $user->forceFill(['password' => $password, 'is_password_temporary' => false, 'remember_token' => Str::random(60)])->save(),
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => 'This link has expired or was already used. Ask for a new one.']);
        }

        return to_route('login')->with('success', $request->boolean('invited') ? 'Welcome! Your password is set: sign in to your clinic.' : 'Password saved. You can sign in now.');
    }
}
