<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\ChangePortalPasswordRequest;
use App\Models\OrganizationSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** A client's own sign-in: their email, and a new password (also how someone who forgot theirs sets one, after a code). */
class AccountController extends Controller
{
    public function edit(Request $request): Response
    {
        $account = $request->user('portal');

        return Inertia::render('portal/Account', [
            'clinic' => OrganizationSettings::current()->messageName(),
            'email' => $account->email,
            'has_password' => $account->hasPassword(),
        ]);
    }

    public function update(ChangePortalPasswordRequest $request): RedirectResponse
    {
        $account = $request->user('portal');
        $account->forceFill(['password' => $request->validated('password')])->save();
        $request->session()->regenerate();   // a new password: this session carries on, under a new id

        return to_route('portal.home')->with('success', 'Your new password is saved.');
    }
}
