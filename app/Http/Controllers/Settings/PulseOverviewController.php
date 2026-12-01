<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Agent\IssuePulseToken;
use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Models\ApiClient;
use App\Services\TwoFactorService;
use App\Support\Settings\PulseReadiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings → Pulse: whether it may answer the clinic's phone, what's missing, and its connections.
 * A token opens every Pulse tool for the clinic, so making one asks for the person's two-step code;
 * it is shown once (flashed for one request, never kept). Turning one off needs no code: it only
 * takes access away. A turned-off token stays off; make a new one instead.
 */
class PulseOverviewController extends Controller
{
    /** Where a new token waits for the page that shows it once. */
    private const FLASH_KEY = 'settings.pulse_token';

    public function show(Request $request): Response
    {
        return Inertia::render('settings/Pulse', [
            'readiness' => PulseReadiness::check(),
            'hasTwoFactor' => $request->user()->hasTwoFactor(),
            'newToken' => $request->session()->get(self::FLASH_KEY),
            'connections' => ApiClient::orderByDesc('id')->get()->map(fn (ApiClient $client) => [
                'ulid' => $client->ulid,
                'name' => $client->name,
                'is_active' => $client->is_active,
                'last_used' => $client->last_used_at?->diffForHumans(),
                'created' => $client->created_at->toFormattedDateString(),
            ]),
        ]);
    }

    public function store(Request $request, IssuePulseToken $issue, TwoFactorService $twoFactor): RedirectResponse
    {
        $input = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string'],
        ]);
        if (! $request->user()->hasTwoFactor()) {
            throw ValidationException::withMessages(['code' => 'Turn on two-step verification for your account first (Account → Security).']);
        }
        if (! $twoFactor->verify($request->user(), preg_replace('/\s+/', '', $input['code']))) {
            throw ValidationException::withMessages(['code' => "That code isn't right. Use the current one from your authenticator app."]);
        }

        $request->session()->flash(self::FLASH_KEY, $issue->handle($input['name'])['token']);

        return back()->with('success', 'Token made. Copy it now: it is shown only once.');
    }

    public function deactivate(ApiClient $apiClient, RecordAuditEvent $recordAuditEvent): RedirectResponse
    {
        $apiClient->update(['is_active' => false]);
        $recordAuditEvent->handle(AuditAction::Update, $apiClient, ['fields' => ['is_active']]);

        return back()->with('warning', "{$apiClient->name} can no longer connect. Pulse calls with that token stop at once.");
    }
}
