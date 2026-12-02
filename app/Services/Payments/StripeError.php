<?php

namespace App\Services\Payments;

use RuntimeException;

/** Stripe said no: its HTTP status and error code, and what that means in plain words. */
final class StripeError extends RuntimeException
{
    /** Decline codes, in words a clinic can tell its client. */
    private const DECLINES = [
        'insufficient_funds' => 'Declined: not enough funds on the card.',
        'expired_card' => 'The card has expired.',
        'lost_card' => 'Declined: the card was reported lost.',
        'stolen_card' => 'Declined: the card was reported stolen.',
        'incorrect_cvc' => 'Declined: the card\'s security code doesn\'t match.',
        'card_velocity_exceeded' => 'Declined: the card is over its limit for now.',
        'do_not_honor' => 'Declined by the bank, with no reason given.',
        'generic_decline' => 'Declined by the bank, with no reason given.',
    ];

    public function __construct(public readonly int $httpStatus, public readonly ?string $stripeCode, string $message, public readonly ?string $paymentIntentId = null)
    {
        parent::__construct($message);
    }

    /** The key itself was refused, or lacks a permission it needs. */
    public function isAboutTheKey(): bool
    {
        return in_array($this->httpStatus, [401, 403], true);
    }

    /** Charging off-session: the bank wants the client to approve it themselves. */
    public function needsTheClient(): bool
    {
        return $this->stripeCode === 'authentication_required';
    }

    /** @param  array<string, mixed>  $error  Stripe's error object */
    public static function from(int $httpStatus, array $error): self
    {
        $code = $error['code'] ?? null;
        $message = match (true) {
            $httpStatus === 401 => "Stripe didn't accept this key. Copy it again from Stripe → Developers → API keys.",
            $httpStatus === 403 => 'This key lacks a permission Vistora needs: '.($error['message'] ?? 'see Stripe').'.',
            $code === 'authentication_required' => 'The bank wants the client to approve this payment themselves.',
            isset(self::DECLINES[$error['decline_code'] ?? '']) => self::DECLINES[$error['decline_code']],
            isset(self::DECLINES[$code ?? '']) => self::DECLINES[$code],
            default => $error['message'] ?? "Stripe answered {$httpStatus}.",
        };

        return new self($httpStatus, $code, $message, $error['payment_intent']['id'] ?? null);
    }
}
