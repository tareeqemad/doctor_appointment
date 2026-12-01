<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Services\TwoFactorService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The signed-in person's own sign-in security (in the clinic app and in the platform console). */
class SecurityController extends Controller
{
    public function show(Request $request, TwoFactorService $twoFactor): Response
    {
        $user = $request->user();
        $setupSecret = $twoFactor->setupSecret($request);

        return Inertia::render('account/Security', [
            'urls' => self::urls($request),
            'twoFactor' => [
                'enabled' => $user->hasTwoFactor(),
                'enabledOn' => $user->mfa_enabled_at?->format('m/d/Y'),
                'recoveryCodesLeft' => count($user->mfa_recovery_codes ?? []),
                'trustDays' => TwoFactorService::TRUST_DAYS,
            ],
            'setup' => $setupSecret && ! $user->hasTwoFactor() ? [
                'qr' => 'data:image/svg+xml;base64,'.base64_encode($twoFactor->qrCode($user, $setupSecret)),
                'key' => trim(chunk_split($setupSecret, 4, ' ')),
            ] : null,
            // Shown once, right after they were made; only their hashes are kept.
            'recoveryCodes' => $request->session()->get('two_factor.recovery_codes'),
        ]);
    }

    /**
     * The page's form addresses: the same screens live under the clinic app and the platform console.
     *
     * @return array<string, string>
     */
    public static function urls(Request $request): array
    {
        $prefix = $request->routeIs('platform.*') ? 'platform.' : '';

        return [
            'security' => route("{$prefix}account.security"),
            'twoFactor' => route("{$prefix}account.two-factor.store"),
            'recoveryCodes' => route("{$prefix}account.recovery-codes.store"),
        ];
    }
}
