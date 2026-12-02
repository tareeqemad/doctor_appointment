<?php

namespace App\Http\Controllers\Settings;

use App\Enums\MessageKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Messages\SaveMessageWordingRequest;
use App\Models\ClinicSettings;
use App\Models\MessageWording;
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
        $settings = ClinicSettings::current();

        return Inertia::render('settings/Messages', [
            'messages' => MessageWords::all(tenant_id())->values()->map(fn (array $words) => [
                'kind' => $words['kind']->value,
                'label' => clinic_words($words['kind']->label()),
                'sent_when' => clinic_words($words['kind']->sentWhen()),
                'group' => $words['kind']->group(),
                'subject' => $words['subject'],
                'body' => $words['body'],
                'seen' => MessageWords::fingerprint($words),
                'status' => badge(MessageWords::status($words)),
                'example' => MessageWords::sample($words['kind'], $settings->message_privacy, $words, $settings->messageName()),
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
            $current = $this->lockedCurrent($kind, $request->input('seen'));
            $suggested = $current['suggested'];

            if ($words['subject'] === $suggested['subject'] && $words['body'] === $suggested['body']) {
                $current['own']?->delete();

                return false;
            }
            ($current['own'] ?? new MessageWording(['kind' => $kind]))->fill([...$words, 'based_on_version' => $suggested['version']])->save();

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

    /** @return array{kind: MessageKind, subject: string, body: string, own: ?MessageWording, suggested: array{subject: string, body: string, version: int}} */
    private function lockedCurrent(MessageKind $kind, string $seen): array
    {
        MessageWording::where('kind', $kind)->lockForUpdate()->first();
        $current = MessageWords::all(tenant_id())[$kind->value];

        if (! hash_equals(MessageWords::fingerprint($current), $seen)) {
            throw ValidationException::withMessages(['seen' => 'Someone changed these words meanwhile. Close this, look at them, then make your change again.']);
        }

        return $current;
    }
}
