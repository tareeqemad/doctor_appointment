<?php

namespace App\Services\Sms;

use Illuminate\Http\Request;

/**
 * What an SMS provider posts to us, read the provider's way: one class per provider (its own routes,
 * /api/sms/{provider}/*), so the rest of the app never knows which one it is. The post is read, the
 * clinic found from it, and only then is the signature checked: a provider may sign with the
 * clinic's own key (TwilioWebhooks).
 *
 * To add a provider: implement this (its own signature check and field names), bind it in
 * AppServiceProvider as 'sms-webhooks.{name}' and give it routes with 'sms-webhook:inbound,{name}'. If the provider answers STOP / START / HELP itself (most do, by default), set
 * SMS_PROVIDER_ANSWERS_KEYWORDS=true so the patient doesn't get two confirmations.
 */
interface SmsWebhooks
{
    /** The request really comes from the provider (its signature, with the current clinic's key where it has one), and isn't an old one replayed. */
    public function isGenuine(Request $request): bool;

    /** A text a patient sent to one of the clinic's numbers. */
    public function inboundText(Request $request): InboundText;

    /** The provider's word on a text we sent: delivered, or not. */
    public function deliveryReport(Request $request): DeliveryReport;
}
