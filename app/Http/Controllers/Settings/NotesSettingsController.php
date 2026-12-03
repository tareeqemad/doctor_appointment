<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Settings\SaveSettings;
use App\Enums\NoteFormat;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateNotesSettingsRequest;
use App\Models\OrganizationSettings;
use App\Services\Pulse\PulseModel;
use Illuminate\Http\RedirectResponse;
use Inertia\Response;

/** Settings → Progress notes: the format a new note starts in, and from which visits notes are tracked. */
class NotesSettingsController extends Controller
{
    use RendersSettingsPage;

    public function __construct(private PulseModel $model) {}

    private const LABELS = [
        'note_format' => 'New notes start as',
        'notes_from' => 'Notes tracked from',
        'note_due_days' => 'Notes due within (days)',
        'ai_note_drafts' => 'Drafts from your own notes (AI)',
    ];

    public function show(): Response
    {
        return $this->settingsPage('settings/Notes', OrganizationSettings::current(), UpdateNotesSettingsRequest::FIELDS, self::LABELS, [
            'formats' => NoteFormat::forEditor(),
            'modelReady' => $this->model->isConfigured(),
        ]);
    }

    public function update(UpdateNotesSettingsRequest $request, SaveSettings $save): RedirectResponse
    {
        $save->handle(OrganizationSettings::current(), $request->values(), $request->input('version'));

        return back()->with('success', 'Progress note settings saved.');
    }
}
