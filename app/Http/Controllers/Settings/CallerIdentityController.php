<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Settings\SaveSettings;
use App\Enums\IdentityCheck;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateCallerIdentityRequest;
use App\Models\OrganizationSettings;
use Illuminate\Http\RedirectResponse;
use Inertia\Response;

/** Settings → Caller identity: how sure Pulse must be of a caller, and whether unverified names show in the inbox. */
class CallerIdentityController extends Controller
{
    use RendersSettingsPage;

    public function show(): Response
    {
        return $this->settingsPage('settings/CallerIdentity', OrganizationSettings::current(), UpdateCallerIdentityRequest::FIELDS, ['identity_check' => 'Checking callers', 'show_caller_name' => 'Show unverified names'], [
            'checks' => collect(IdentityCheck::cases())->map(fn (IdentityCheck $check) => ['value' => $check->value, 'label' => $check->label(), 'description' => $check->description(), 'strength' => $check->strength(), 'recommended' => $check === IdentityCheck::CodeWhenRisky]),
        ]);
    }

    public function update(UpdateCallerIdentityRequest $request, SaveSettings $save): RedirectResponse
    {
        $save->handle(OrganizationSettings::current(), $request->values(), $request->input('version'));

        return back()->with('success', 'Caller identity saved. It applies to the next call.');
    }
}
