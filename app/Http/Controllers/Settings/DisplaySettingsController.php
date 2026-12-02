<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Settings\SaveSettings;
use App\Enums\PeopleTerm;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateDisplaySettingsRequest;
use App\Models\ClinicSettings;
use Illuminate\Http\RedirectResponse;
use Inertia\Response;

/** Settings → Words & display: what the screens call the people seen, and whether record numbers show. */
class DisplaySettingsController extends Controller
{
    use RendersSettingsPage;

    private const LABELS = [
        'people_term' => 'The people you see are',
        'show_mrn' => 'Show record numbers (MRN)',
    ];

    public function show(): Response
    {
        return $this->settingsPage('settings/Display', ClinicSettings::current(), UpdateDisplaySettingsRequest::FIELDS, self::LABELS, [
            'terms' => enum_options(PeopleTerm::class),
        ]);
    }

    public function update(UpdateDisplaySettingsRequest $request, SaveSettings $save): RedirectResponse
    {
        $save->handle(ClinicSettings::current(), $request->values(), $request->input('version'));
        app()->forgetInstance('clinic.display');   // read once per request: from here on, the new words

        return back()->with('success', 'Words and display saved.');
    }
}
