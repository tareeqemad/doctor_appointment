<?php

namespace App\Http\Controllers\Settings;

use App\Enums\IdentityCheck;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateClinicSettingsRequest;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Settings → Clinic: how booking, cancellations and checking callers work at this clinic. */
class ClinicSettingsController extends Controller
{
    public function edit(): Response
    {
        $clinic = Organization::current();

        return Inertia::render('settings/Clinic', [
            'settings' => collect(Organization::SETTINGS)->keys()->mapWithKeys(fn (string $key) => [$key => $clinic->setting($key)])->put('urgent_alert_phone', phone_format($clinic->setting('urgent_alert_phone'))),
            'slotSteps' => UpdateClinicSettingsRequest::SLOT_STEPS,
            'identityChecks' => enum_options(IdentityCheck::class),
            'bookingUrl' => route('booking.show', $clinic->ulid),
        ]);
    }

    public function update(UpdateClinicSettingsRequest $request): RedirectResponse
    {
        $clinic = Organization::current();
        $clinic->update(['settings' => [
            ...($clinic->settings ?? []),
            ...$request->validated(),
            'late_cancel_policy' => $request->input('late_cancel_policy') ?: null,
            'urgent_alert_phone' => $request->input('urgent_alert_phone'),
            'show_caller_name' => $request->boolean('show_caller_name'),
        ]]);

        return back()->with('success', 'Clinic settings saved.');
    }
}
