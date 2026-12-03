<?php

namespace App\Http\Controllers\Settings;

use App\Enums\MessageKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Messages\SaveMessageWordingRequest;
use App\Models\MessageWording;
use App\Models\OrganizationSettings;
use App\Support\Messaging\MessageWords;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings → Message wording: what each message to clients says. The platform's suggestion until the
 * clinic writes its own; back to the suggestion at any time; told when the suggestion changes under
 * its own words, to take it or keep theirs.
 */
class MessageWordingController extends Controller
{
    public function index(): Response
    {
        $settings = OrganizationSettings::current();
        $name = $settings->messageName();

        return Inertia::render('settings/Messages', [
            'groups' => MessageKind::groups(),
            'messages' => MessageWords::all(tenant_id())->values()->map(fn (array $words) => [
                ...$words['kind']->row(),
                'subject' => $words['subject'],
                'body' => $words['body'],
                'seen' => MessageWords::fingerprint($words),
                'status' => badge(MessageWords::status($words)),
                'example' => MessageWords::sample($words['kind'], $settings->message_privacy, $words, $name),
                'suggested' => [...array_intersect_key($words['suggested'], array_flip(['subject', 'body'])), 'at' => $words['suggested']['at']?->diffForHumans()],
                'changed_by' => $words['own']?->updatedBy?->name,
                'changed_at' => $words['own']?->updated_at->diffForHumans(),
            ]),
            'tokens' => MessageWords::tokens(),
            'privacy' => $settings->message_privacy->value,
        ]);
    }

    /** Saves the clinic's words; words that match the suggestion go back to it (and follow it again). */
    public function update(SaveMessageWordingRequest $request, MessageKind $kind): RedirectResponse
    {
        $words = $request->words();

        $isOwn = DB::transaction(function () use ($request, $kind, $words) {
            $own = MessageWording::where('kind', $kind)->lockForUpdate()->first();
            $suggested = MessageWords::suggestions()[$kind->value];
            $current = $own?->only('subject', 'body') ?? $suggested;
            if (! hash_equals(MessageWords::fingerprint($current), $request->input('seen'))) {
                throw ValidationException::withMessages(['seen' => 'Someone changed these words meanwhile. Close this, look at them, then make your change again.']);
            }

            if ($words['subject'] === $suggested['subject'] && $words['body'] === $suggested['body']) {
                $own?->delete();

                return false;
            }
            ($own ?? new MessageWording(['kind' => $kind]))->fill([...$words, 'based_on_version' => $suggested['version']])->save();

            return true;
        });

        return back()->with('success', $isOwn ? 'Saved: messages from now on say this.' : 'These are the suggested words: back to the suggestion.');
    }

    /** Back to the platform's suggestion. */
    public function destroy(MessageKind $kind): RedirectResponse
    {
        MessageWording::where('kind', $kind)->first()?->delete();

        return back()->with('success', 'Back to the suggested words.');
    }

    /** The suggestion changed: the clinic keeps its own words, and isn't asked again until it changes once more. */
    public function keep(MessageKind $kind): RedirectResponse
    {
        MessageWording::where('kind', $kind)->firstOrFail()->update(['based_on_version' => MessageWords::suggestions()[$kind->value]['version']]);

        return back()->with('success', 'Kept your words.');
    }
}
