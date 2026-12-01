<?php

namespace App\Services\Sms;

/**
 * The provider's word on a text we sent (`providerId` is what SmsService::send returned): delivered
 * (true), not delivered (false, and why), or still on its way (null: queued, sent to the carrier).
 */
final readonly class DeliveryReport
{
    public function __construct(
        public string $providerId,
        public ?bool $delivered,
        public ?string $reason = null,
    ) {}
}
