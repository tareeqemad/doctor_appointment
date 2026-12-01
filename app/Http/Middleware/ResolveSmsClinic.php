<?php

namespace App\Http\Middleware;

use App\Services\Sms\SmsWebhooks;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware 'sms-webhook:inbound' / 'sms-webhook:status': what the SMS provider posts. First
 * the provider's signature (SmsWebhooks), then the clinic, through database functions made for this
 * (RLS hides every clinic until one is set): an inbound text by the clinic number it was sent to, a
 * delivery report by the text it is about. The parsed post is kept on the request ('sms').
 *
 * A report about a text that isn't a patient's (a booking code) has no clinic: answered 204, nothing
 * to record. A text to a number no clinic has is a setup mistake: 404, so it shows in the provider's logs.
 */
class ResolveSmsClinic extends ResolveOrganization
{
    public function __construct(private SmsWebhooks $webhooks) {}

    public function handle(Request $request, Closure $next, string $kind = 'inbound'): Response
    {
        abort_unless($this->webhooks->isGenuine($request), 403);

        if ($kind === 'inbound') {
            $sms = $this->webhooks->inboundText($request);
            $organizationId = DB::selectOne('SELECT organization_id FROM tenant_for_inbound_number(?)', [$sms->to])?->organization_id;
            abort_if($organizationId === null, 404);
        } else {
            $sms = $this->webhooks->deliveryReport($request);
            $organizationId = $sms->providerId === '' ? null : DB::selectOne('SELECT tenant_for_sent_text(?) AS id', [$sms->providerId])?->id;
            if ($organizationId === null) {
                return response()->noContent();
            }
        }

        app(TenantContext::class)->enter($organizationId);
        $request->attributes->set('sms', $sms);

        return $next($request);
    }
}
