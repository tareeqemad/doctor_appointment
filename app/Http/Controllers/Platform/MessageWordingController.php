<?php

namespace App\Http\Controllers\Platform;

use App\Enums\MessageKind;
use App\Enums\MessagePrivacy;
use App\Http\Controllers\Controller;
use App\Http\Requests\Messages\SaveMessageWordingRequest;
use App\Models\MessageWording;
use App\Models\Organization;
use App\Models\PlatformMessageWording;
use App\Support\Messaging\MessageWords;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Platform → Message wording: the words every clinic's messages to clients say until it writes its
 * own. A save is a new version: it reaches the clinics that kept the suggestion at once, and tells the
 * others. Every version stays, so any of them (or Vistora's original) can be brought back.
 */
class MessageWordingController extends Controller
{
    public function index(Request $request): Response
    {
        $ownWords = MessageWording::query()->toBase()->selectRaw('kind, count(*) AS clinics')->groupBy('kind')->pluck('clinics', 'kind');
        $suggestions = MessageWords::suggestions();

        return Inertia::render('platform/Messages', [
            'messages' => collect(MessageKind::cases())->map(fn (MessageKind $kind) => [
                'kind' => $kind->value,
                'label' => clinic_words($kind->label()),
                'sent_when' => clinic_words($kind->sentWhen()),
                'group' => $kind->group(),
                ...($words = $suggestions[$kind->value]),
                'at' => $words['at']?->diffForHumans(),
                'seen' => (string) $words['version'],
                'example' => MessageWords::sample($kind, MessagePrivacy::Discreet, $words, MessageWords::SAMPLE_CLINIC),
                'own_clinics' => (int) ($ownWords[$kind->value] ?? 0),
            ]),
            'clinics' => Organization::where('is_active', true)->count(),
            'tokens' => MessageWords::tokens(),
            'versions' => Inertia::optional(fn () => $this->versions(MessageKind::from($request->query('kind')))),
        ]);
    }

    /** A new version, if the words changed. */
    public function update(SaveMessageWordingRequest $request, MessageKind $kind): RedirectResponse
    {
        $words = $request->words();

        $saved = DB::transaction(function () use ($request, $kind, $words) {
            $latest = PlatformMessageWording::with('createdBy:id,name')->where('kind', $kind)->orderByDesc('version')->lockForUpdate()->first();
            if ((string) ($latest->version ?? 0) !== $request->input('seen')) {
                throw ValidationException::withMessages(['seen' => ($latest?->createdBy?->name ?? 'Someone').' saved new words meanwhile. Close this, look at them, then make your change again.']);
            }
            if (($latest?->only('subject', 'body') ?? $kind->builtIn()) === $words) {
                return null;
            }

            return PlatformMessageWording::create([...$words, 'kind' => $kind, 'version' => ($latest->version ?? 0) + 1]);
        });

        return back()->with('success', $saved
            ? "Saved as version {$saved->version}: clinics that use the suggestion send it from now on."
            : 'Nothing changed: these are the words clinics already get.');
    }

    /**
     * The kind's versions, newest first, ending with Vistora's original (version 0).
     *
     * @return list<array{version: int, subject: string, body: string, by: ?string, at: ?string}>
     */
    private function versions(MessageKind $kind): array
    {
        return PlatformMessageWording::with('createdBy:id,name')->where('kind', $kind)->orderByDesc('version')->limit(20)->get()
            ->map(fn (PlatformMessageWording $words) => [...$words->only('version', 'subject', 'body'), 'by' => $words->createdBy?->name, 'at' => $words->created_at->format('M j, Y g:i A')])
            ->push([...$kind->builtIn(), 'version' => 0, 'by' => null, 'at' => null])
            ->all();
    }
}
