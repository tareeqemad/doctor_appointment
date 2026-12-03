<?php

namespace App\Services\Sms;

use App\Models\OrganizationMessagingAccount;
use App\Support\BlindIndex;
use Illuminate\Http\Request;

/**
 * What Twilio posts to /api/sms/twilio/*: form fields, signed (X-Twilio-Signature) with the auth token
 * of the clinic's own account. So the clinic is found first (by the number texted, or the text the
 * report is about) and the signature is checked with its token.
 */
final class TwilioWebhooks implements SmsWebhooks
{
    /** The address Twilio posts to: set on the clinic's number (inbound) and on each text (status), and signed over. */
    public static function url(string $kind): string
    {
        return rtrim((string) config('app.url'), '/').route("api.sms.twilio.{$kind}", absolute: false);
    }

    public function isGenuine(Request $request): bool
    {
        $account = OrganizationMessagingAccount::where('organization_id', tenant_id())->first();
        $kind = $request->routeIs('api.sms.twilio.status') ? 'status' : 'inbound';

        return $account !== null && hash_equals(self::sign($account->auth_token, self::url($kind), $request->post()), (string) $request->header('X-Twilio-Signature'));
    }

    public function inboundText(Request $request): InboundText
    {
        return new InboundText(
            from: BlindIndex::normalizePhone((string) $request->post('From')),
            to: BlindIndex::normalizePhone((string) $request->post('To')),
            body: (string) $request->post('Body'),
            providerId: (string) $request->post('MessageSid'),
        );
    }

    public function deliveryReport(Request $request): DeliveryReport
    {
        $code = is_numeric($request->post('ErrorCode')) ? (int) $request->post('ErrorCode') : null;

        return new DeliveryReport(
            providerId: (string) $request->post('MessageSid'),
            delivered: match ($request->post('MessageStatus')) {
                'delivered' => true,
                'failed', 'undelivered' => false,
                default => null,
            },
            reason: TwilioError::reason($code),
        );
    }

    /** Twilio's signature: HMAC-SHA1 (the auth token) of the URL and each field, name then value, sorted by name. */
    public static function sign(#[\SensitiveParameter] string $authToken, string $url, array $fields): string
    {
        ksort($fields, SORT_STRING);

        return base64_encode(hash_hmac('sha1', $url.collect($fields)->map(fn ($value, string $name) => $name.$value)->implode(''), $authToken, true));
    }
}
