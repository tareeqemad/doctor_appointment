<?php

namespace App\Http\Controllers\Sms;

use App\Actions\Messages\ReceiveText;
use App\Actions\Messages\RecordDeliveryReport;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * What the SMS provider posts: texts patients send, and reports on texts we sent. The provider and the
 * clinic are checked and the post is read before this (middleware 'sms-webhook'); both answer 204, so
 * the provider sends nothing back to the patient on its own.
 */
class SmsWebhookController extends Controller
{
    public function inbound(Request $request, ReceiveText $receive): Response
    {
        $receive->handle($request->attributes->get('sms'));

        return response()->noContent();
    }

    public function status(Request $request, RecordDeliveryReport $record): Response
    {
        $record->handle($request->attributes->get('sms'));

        return response()->noContent();
    }
}
