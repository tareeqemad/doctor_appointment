<?php

namespace App\Support\Messaging;

use App\Actions\Messages\MessagePatient;
use App\Enums\Channel;
use App\Models\Patient;
use App\Services\SmsService;

/**
 * What staff are told after a change the client hears about (a move, an answer to a request): how it
 * reaches them, as MessagePatient will send it, or that it doesn't. Never "they get a text" while the
 * clinic's texting is off or they agreed to none: staff then know to tell them themselves.
 */
final class HowTheyHear
{
    /**
     * `$what`: the end of the sentence, "with the new time". `$mustReach`: a message that falls back to
     * a call from the inbox when nothing reaches them (CallInstead).
     */
    public static function about(Patient $patient, string $what, bool $mustReach = false): string
    {
        $reach = MessagePatient::reaches($patient);
        if ($reach !== null) {
            $who = $reach['guardian'] ? 'Their guardian gets' : 'They get';

            return $reach['channel'] === Channel::Email ? "{$who} an email {$what}." : "{$who} a text {$what}.";
        }

        $why = SmsService::canText($patient->organization_id) ? 'No text or email reaches them' : "The clinic's texting isn't on yet";

        return $mustReach ? "{$why}, so a call to them waits in the inbox." : "{$why}: let them know yourself.";
    }
}
