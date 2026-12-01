<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\ConfirmPasswordRequest;
use App\Services\TwoFactorService;
use Illuminate\Http\RedirectResponse;

/** A new set of recovery codes; the old ones stop working. */
class RecoveryCodeController extends Controller
{
    public function store(ConfirmPasswordRequest $request, TwoFactorService $twoFactor): RedirectResponse
    {
        abort_unless($request->user()->hasTwoFactor(), 404);

        return back()
            ->with('two_factor.recovery_codes', $twoFactor->newRecoveryCodes($request->user()))
            ->with('success', 'New recovery codes are ready. The old ones no longer work.');
    }
}
