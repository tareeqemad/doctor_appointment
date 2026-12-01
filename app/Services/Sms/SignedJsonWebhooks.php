<?php

namespace App\Services\Sms;

use App\Support\BlindIndex;
use Illuminate\Http\Request;

/**
 * Webhooks in our own format, until the clinic's SMS provider is chosen (and for a provider or relay
 * that can send it). JSON, signed with the shared secret services.sms.webhook_secret:
 *
 *   X-Sms-Timestamp: unix seconds        (older than MAX_AGE_SECONDS is refused: no replays)
 *   X-Sms-Signature: hex HMAC-SHA256 of "{timestamp}.{raw body}"
 *
 *   inbound text:     {"id": "...", "from": "+1...", "to": "+1...", "body": "..."}
 *   delivery report:  {"id": "...", "status": "queued" | "sent" | "delivered" | "failed" | "undelivered", "reason": "..."}
 */
class SignedJsonWebhooks implements SmsWebhooks
{
    public const MAX_AGE_SECONDS = 300;

    public function __construct(private ?string $secret) {}

    public function isGenuine(Request $request): bool
    {
        $timestamp = (string) $request->header('X-Sms-Timestamp');
        if ($this->secret === null || $this->secret === '' || ! ctype_digit($timestamp) || abs(now()->getTimestamp() - (int) $timestamp) > self::MAX_AGE_SECONDS) {
            return false;
        }

        return hash_equals(self::sign($this->secret, $timestamp, $request->getContent()), (string) $request->header('X-Sms-Signature'));
    }

    public function inboundText(Request $request): InboundText
    {
        return new InboundText(
            from: BlindIndex::normalizePhone((string) $request->json('from')),
            to: BlindIndex::normalizePhone((string) $request->json('to')),
            body: (string) $request->json('body'),
            providerId: (string) $request->json('id'),
        );
    }

    public function deliveryReport(Request $request): DeliveryReport
    {
        return new DeliveryReport(
            providerId: (string) $request->json('id'),
            delivered: match ($request->json('status')) {
                'delivered' => true,
                'failed', 'undelivered' => false,
                default => null,
            },
            reason: $request->json('reason'),
        );
    }

    /** The signature a sender puts on a body. */
    public static function sign(string $secret, string $timestamp, string $body): string
    {
        return hash_hmac('sha256', "{$timestamp}.{$body}", $secret);
    }
}
