<?php

namespace App\Actions\Portal;

use App\Enums\ConsentPurpose;
use App\Enums\ConsentSource;
use App\Enums\ConsentType;
use App\Enums\GrantStatus;
use App\Models\PatientAccessToken;
use App\Models\PatientAccount;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A client opens their invitation: the account for the invited address is made (with the password they
 * chose), or, when they already have one (a client of another clinic too), the one they signed in to; the
 * clinic's chart opens to it (the grant turns active) and the link is used up. Their agreement to the
 * portal's terms is kept on the chart like any consent.
 */
class AcceptPortalInvite
{
    /** What they agree to when they set up their account: shown on the page, kept with the consent by its version. */
    public const TERMS = 'I am the person this invitation was sent to. I will keep my sign-in to myself. I understand the portal shows my details, forms and sessions with this clinic, and that the clinic can see what I enter.';

    public const TERMS_VERSION = 'portal-terms-2026-12';

    public function handle(PatientAccessToken $link, ?PatientAccount $signedIn, ?string $password = null): PatientAccount
    {
        return DB::transaction(function () use ($link, $signedIn, $password) {
            $link = PatientAccessToken::with('grant.email', 'patient')->whereKey($link->id)->lockForUpdate()->firstOrFail();
            abort_if($link->revoked_at !== null || $link->expires_at->isPast(), 404);
            $grant = $link->grant;
            $address = $grant->email->email;

            $account = PatientAccount::withEmail($address)->first();
            if ($signedIn !== null && ! $signedIn->is($account)) {
                // the invitation is for another address than the account open in this browser
                throw ValidationException::withMessages(['email' => 'You’re signed in to a different portal account. Sign out, then open this link again.']);
            }
            if ($account === null) {
                $account = PatientAccount::create(['email' => $address, 'password' => $password, 'email_verified_at' => now()]);
            } elseif ($signedIn === null) {
                // an account for that address exists: only its owner, signed in, adds this clinic to it
                throw ValidationException::withMessages(['email' => 'You already have a portal account with this email: sign in to add this clinic to it.']);
            }

            $grant->update(['patient_account_id' => $account->id, 'status' => GrantStatus::Active, 'accepted_at' => now()]);
            $link->update(['use_count' => $link->use_count + 1, 'last_used_at' => now(), 'revoked_at' => now()]);

            $link->patient->consents()->create([
                'consent_type' => ConsentType::PrivacyNotice,
                'purpose' => ConsentPurpose::Care,
                'is_granted' => true,
                'disclosure_version' => self::TERMS_VERSION,
                'source' => ConsentSource::Portal,
                'decided_at' => now(),
            ]);

            return $account;
        });
    }
}
