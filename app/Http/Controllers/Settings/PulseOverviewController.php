<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\ApiClient;
use App\Support\Settings\PulseReadiness;
use Inertia\Inertia;
use Inertia\Response;

/** Settings → Pulse: whether it may answer the clinic's phone, what's missing, and its connection. */
class PulseOverviewController extends Controller
{
    public function show(): Response
    {
        return Inertia::render('settings/Pulse', [
            'readiness' => PulseReadiness::check(),
            'connections' => ApiClient::orderByDesc('id')->get()->map(fn (ApiClient $client) => [
                'ulid' => $client->ulid,
                'name' => $client->name,
                'is_active' => $client->is_active,
                'last_used' => $client->last_used_at?->diffForHumans(),
                'created' => $client->created_at->toFormattedDateString(),
            ]),
        ]);
    }
}
