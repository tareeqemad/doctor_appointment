<?php

namespace App\Http\Controllers\Appointments;

use App\Enums\VisitMode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Appointments\ChangeVideoLinkRequest;
use App\Models\Appointment;
use Illuminate\Http\RedirectResponse;

/**
 * Where a video session is joined, when it isn't its provider's room: a meeting made for it (a couple's
 * session in another room, a link the provider's video service gave). Cleared, it goes back to the room.
 * Its client gets it from then on: in the join reminder, the portal and the session's link.
 */
class ChangeVideoLinkController extends Controller
{
    public function __invoke(ChangeVideoLinkRequest $request, Appointment $appointment): RedirectResponse
    {
        abort_unless($appointment->visit_mode === VisitMode::Telehealth, 409, clinic_words('Only :a_visit by video has a video link.'));
        abort_if($appointment->ends_at->isPast(), 409, clinic_words('This :visit is over.'));
        $appointment->update(['video_url' => $request->validated('video_url')]);

        return back()->with('success', $appointment->video_url ? clinic_words('Video link saved for this :visit.') : clinic_words('This :visit uses the provider\'s video room again.'));
    }
}
