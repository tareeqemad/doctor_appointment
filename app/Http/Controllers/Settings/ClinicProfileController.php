<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Settings\SaveSettings;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateClinicProfileRequest;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Inertia\Response;

/** Settings → Clinic profile: who the clinic is (its name everywhere, its NPI on claims, its home time zone). */
class ClinicProfileController extends Controller
{
    use RendersSettingsPage;

    private const LABELS = ['name' => 'Name', 'legal_name' => 'Legal name', 'npi' => 'NPI', 'ein' => 'Tax id (EIN)', 'timezone' => 'Time zone'];

    public function show(): Response
    {
        return $this->settingsPage('settings/Profile', Organization::current(), UpdateClinicProfileRequest::FIELDS, self::LABELS, [
            'timezones' => collect(config('ui.timezones'))->map(fn (string $label, string $value) => compact('value', 'label'))->values(),
        ]);
    }

    public function update(UpdateClinicProfileRequest $request, SaveSettings $save): RedirectResponse
    {
        $save->handle(Organization::current(), $request->values(), $request->input('version'));

        return back()->with('success', 'Clinic profile saved.');
    }
}
