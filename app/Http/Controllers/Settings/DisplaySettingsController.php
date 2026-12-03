<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Settings\SaveSettings;
use App\Enums\PeopleTerm;
use App\Enums\VisitTerm;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateDisplaySettingsRequest;
use App\Models\OrganizationSettings;
use Illuminate\Http\RedirectResponse;
use Inertia\Response;

/** Settings → Words & display: what the screens call the people seen and their booked times, and whether record numbers show. */
class DisplaySettingsController extends Controller
{
    use RendersSettingsPage;

    private const LABELS = [
        'people_term' => 'The people you see are',
        'visit_term' => 'A booked time is a',
        'show_mrn' => 'Show record numbers (MRN)',
    ];

    public function show(): Response
    {
        return $this->settingsPage('settings/Display', OrganizationSettings::current(), UpdateDisplaySettingsRequest::FIELDS, self::LABELS, [
            'terms' => enum_options(PeopleTerm::class),
            'visitTerms' => enum_options(VisitTerm::class),
        ]);
    }

    public function update(UpdateDisplaySettingsRequest $request, SaveSettings $save): RedirectResponse
    {
        $save->handle(OrganizationSettings::current(), $request->values(), $request->input('version'));
        app()->forgetInstance('clinic.display');   // read once per request: from here on, the new words

        return back()->with('success', 'Words and display saved.');
    }
}
