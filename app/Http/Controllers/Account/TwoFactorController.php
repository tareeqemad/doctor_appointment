<?php

namespace App\Http\Controllers\Account;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\ConfirmPasswordRequest;
use App\Http\Requests\Account\ConfirmTwoFactorRequest;
use App\Services\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Turning two-step verification on (start: a new key to scan; update: the first code proves it
 * works) and off (needs the password).
 */
class TwoFactorController extends Controller
{
    public function store(Request $request, TwoFactorService $twoFactor): RedirectResponse
    {
        $twoFactor->startSetup($request);

        return back();
    }

    public function update(ConfirmTwoFactorRequest $request, TwoFactorService $twoFactor, RecordAuditEvent $recordAuditEvent): RedirectResponse
    {
        $user = $request->user();
        $secret = $twoFactor->setupSecret($request);

        if ($secret === null || ! $twoFactor->matches($secret, $request->input('code'))) {
            throw ValidationException::withMessages(['code' => 'That code is not right. Check the time on your phone and try the newest code.']);
        }

        $user->forceFill(['mfa_secret' => $secret, 'mfa_enabled_at' => now(), 'mfa_last_used_step' => null])->save();
        $twoFactor->forgetSetup($request);
        $codes = $twoFactor->newRecoveryCodes($user);
        $recordAuditEvent->handle(AuditAction::MfaEnabled, $user);

        return back()
            ->with('two_factor.recovery_codes', $codes)
            ->with('success', 'Two-step verification is on.');
    }

    public function destroy(ConfirmPasswordRequest $request, RecordAuditEvent $recordAuditEvent): RedirectResponse
    {
        $user = $request->user();
        $user->forceFill(['mfa_secret' => null, 'mfa_enabled_at' => null, 'mfa_recovery_codes' => null, 'mfa_last_used_step' => null])->save();
        $recordAuditEvent->handle(AuditAction::MfaDisabled, $user);

        return back()->with('warning', 'Two-step verification is off.');
    }
}
