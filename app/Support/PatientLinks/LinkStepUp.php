<?php

namespace App\Support\PatientLinks;

use App\Models\PatientAccessToken;
use Illuminate\Http\Request;

/**
 * A private link's second step: its person's date of birth, before it shows anything clinical (their
 * forms; for a discreet client, who their session is with and where). Given once per browser for that
 * person, so a new link to them (their session moved) opens straight away; a link that guesses wrong
 * MOST_TRIES times stops working (the clinic sends a new one).
 */
final class LinkStepUp
{
    public const MOST_TRIES = 5;

    public static function isDone(Request $request, PatientAccessToken $link): bool
    {
        return $request->session()->get(self::key($link), false) === true;
    }

    /** @return string|null why it didn't open (null: it did) */
    public static function attempt(Request $request, PatientAccessToken $link, string $dateOfBirth): ?string
    {
        // a chart without a date of birth has nothing to check against: never opened by a guess (the portal is their way in)
        if ($link->patient->date_of_birth === null) {
            return 'This link can’t open yet: ask the clinic to invite you to its client portal.';
        }
        if ($link->patient->date_of_birth->toDateString() === $dateOfBirth) {
            $request->session()->put(self::key($link), true);
            $link->forceFill(['stepped_up_at' => now()])->save();

            return null;
        }

        $link->forceFill(['failed_step_ups' => $link->failed_step_ups + 1, 'revoked_at' => $link->failed_step_ups + 1 >= self::MOST_TRIES ? now() : null])->save();

        return $link->revoked_at
            ? 'That doesn’t match. This link no longer works: ask the clinic for a new one.'
            : 'That doesn’t match what the clinic has. Try again.';
    }

    private static function key(PatientAccessToken $link): string
    {
        return "link-step-up.{$link->organization_id}.{$link->patient_id}";
    }
}
