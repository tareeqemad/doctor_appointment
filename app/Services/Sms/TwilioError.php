<?php

namespace App\Services\Sms;

use RuntimeException;

/** Twilio said no: its HTTP status and error code, and what that means in plain words. */
final class TwilioError extends RuntimeException
{
    /** They replied STOP to the clinic's number: Twilio texts them nothing until they reply START. */
    public const UNSUBSCRIBED = 21610;

    /** Error codes about the account, not one message: sending stops until it's fixed. */
    private const ACCOUNT_CODES = [20003, 20005, 20006, 20008];

    /** What Twilio's codes mean, for the clinic (a failed text, a delivery report). */
    private const REASONS = [
        20003 => "Twilio didn't accept the Account SID and Auth Token.",
        20005 => 'The Twilio account is suspended or closed.',
        21211 => 'Not a valid phone number.',
        21408 => "The Twilio account isn't allowed to text that region.",
        21606 => "This Twilio number can't send texts.",
        21610 => "They replied STOP: Twilio won't text them until they reply START.",
        21614 => 'Not a mobile number.',
        30003 => 'Their phone is off or out of reach.',
        30004 => 'Their carrier or phone blocked it.',
        30005 => "The number doesn't exist.",
        30006 => "A landline can't get texts.",
        30007 => 'The carrier filtered it as spam.',
        30008 => 'The carrier gave no reason.',
        30034 => "The clinic's number isn't registered for business texting (A2P 10DLC).",
    ];

    public function __construct(public readonly int $httpStatus, public readonly ?int $twilioCode, string $message)
    {
        parent::__construct($message);
    }

    /** Sending stops for the whole account (a token changed, a suspended account), not just this text. */
    public function isAboutTheAccount(): bool
    {
        return in_array($this->httpStatus, [401, 403], true) || in_array($this->twilioCode, self::ACCOUNT_CODES, true);
    }

    public static function reason(?int $code): ?string
    {
        return $code === null ? null : (self::REASONS[$code] ?? "Twilio error {$code}.");
    }
}
