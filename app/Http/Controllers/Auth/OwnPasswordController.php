<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChooseOwnPasswordRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** First sign-in with a password they were handed: they choose their own (RequireOwnPassword sends them here). */
class OwnPasswordController extends Controller
{
    public function create(Request $request): Response|RedirectResponse
    {
        if (! $request->user()->is_password_temporary) {
            return to_route('dashboard');
        }

        return Inertia::render('auth/ResetPassword', ['email' => $request->user()->email, 'ownPassword' => true]);
    }

    public function store(ChooseOwnPasswordRequest $request): RedirectResponse
    {
        $request->user()->forceFill(['password' => $request->validated('password'), 'is_password_temporary' => false, 'remember_token' => Str::random(60)])->save();

        return redirect()->intended(route('dashboard'))->with('success', 'Your password is set. Welcome!');
    }
}
