<?php

namespace App\Enums;

/**
 * What the key a clinic makes for Vistora in Stripe must be allowed to do, as Stripe names it on the
 * key's page. Each is checked on its own (CheckPayments): one missing stops only what needs it.
 */
enum StripePermission: string
{
    case Customers = 'customers';

    case PaymentMethods = 'payment_methods';

    case Charges = 'charges';

    case PaymentIntents = 'payment_intents';

    /** As Stripe's key page shows it: what to pick there. */
    public function label(): string
    {
        return match ($this) {
            self::Customers => 'Customers: Read',
            self::PaymentMethods => 'PaymentMethods: Read',
            self::Charges => 'Charges: Read',
            self::PaymentIntents => 'PaymentIntents: Write',
        };
    }

    /** What Vistora can't do while it is missing. */
    public function without(): string
    {
        return match ($this) {
            self::Customers => clinic_words('new customers in Stripe are not read in or linked to their :people'),
            self::PaymentMethods => 'new saved cards are not read in',
            self::Charges => clinic_words('a :person\'s chart shows only the payments made from Vistora, not their whole Stripe history'),
            self::PaymentIntents => 'no one can charge a saved card from Vistora',
        };
    }

    /** The GET that proves it (a read: a key that may write may read). */
    public function probe(): string
    {
        return match ($this) {
            self::Customers => '/customers',
            self::PaymentMethods => '/payment_methods',
            self::Charges => '/charges',
            self::PaymentIntents => '/payment_intents',
        };
    }
}
