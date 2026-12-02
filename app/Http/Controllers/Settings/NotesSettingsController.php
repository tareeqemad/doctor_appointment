<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Settings\SaveSettings;
use App\Enums\NoteFormat;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateNotesSettingsRequest;
use App\Models\ClinicSettings;
use Illuminate\Http\RedirectResponse;
use Inertia\Response;

/** Settings → Progress notes: the format a new note starts in, and from which visits notes are tracked. */
class NotesSettingsController extends Controller
{
    use RendersSettingsPage;

    private const LABELS = [
        'note_format' => 'New notes start as',
        'notes_from' => 'Notes tracked from',
    ];

    public function show(): Response
    {
        return $this->settingsPage('settings/Notes', ClinicSettings::current(), UpdateNotesSettingsRequest::FIELDS, self::LABELS, [
            'formats' => NoteFormat::forEditor(),
        ]);
    }

    public function update(UpdateNotesSettingsRequest $request, SaveSettings $save): RedirectResponse
    {
        $save->handle(ClinicSettings::current(), $request->values(), $request->input('version'));

        return back()->with('success', 'Progress note settings saved.');
    }
}
