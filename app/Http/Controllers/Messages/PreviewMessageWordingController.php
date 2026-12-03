<?php

namespace App\Http\Controllers\Messages;

use App\Enums\MessageKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Messages\PreviewMessageWordingRequest;
use App\Models\OrganizationSettings;
use App\Support\Messaging\MessageWords;
use Illuminate\Http\JsonResponse;

/** As they're typed (Settings → Message wording, or the platform's): the words at each privacy level, what they cost, what's wrong. */
class PreviewMessageWordingController extends Controller
{
    public function __invoke(PreviewMessageWordingRequest $request): JsonResponse
    {
        $kind = MessageKind::from($request->input('kind'));
        $words = ['subject' => (string) $request->input('subject'), 'body' => (string) $request->input('body')];

        return response()->json([
            'levels' => MessageWords::preview($kind, $words, tenant_id() !== null ? OrganizationSettings::current()->messageName() : MessageWords::SAMPLE_CLINIC),
            'problems' => MessageWords::problems($kind, $words['subject'], $words['body']),
        ]);
    }
}
