<?php

namespace App\Services\Sms;

/** A text a patient sent: from their number to the clinic's (both E.164), with the provider's id for it. */
final readonly class InboundText
{
    public function __construct(
        public string $from,
        public string $to,
        public string $body,
        public string $providerId,
    ) {}
}
