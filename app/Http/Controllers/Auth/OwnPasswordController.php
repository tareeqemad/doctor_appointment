<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChooseOwnPasswordRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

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

    /** A full page load: the app has a different root view (the Blade shell, with its libraries) than this page. */
    public function store(ChooseOwnPasswordRequest $request): HttpResponse
    {
        $request->user()->forceFill(['password' => $request->validated('password'), 'is_password_temporary' => false, 'remember_token' => Str::random(60)])->save();
        $request->session()->flash('success', 'Your password is set. Welcome!');

        return Inertia::location($request->session()->pull('url.intended', route('dashboard')));
    }
}
