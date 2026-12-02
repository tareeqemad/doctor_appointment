<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Support\Settings\SettingsOverview;
use App\Support\Settings\SetupChecklist;
use Inertia\Inertia;
use Inertia\Response;

/** Settings home: what's left to set up, and every page with how it's set today. */
class SettingsHomeController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('settings/Home', [
            'summaries' => SettingsOverview::summaries(),
            'checklist' => SetupChecklist::forCurrentClinic(),
        ]);
    }
}
