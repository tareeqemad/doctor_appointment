<?php

namespace App\Http\Controllers\Notes;

use App\Actions\Notes\NoteAuthor;
use App\Http\Controllers\Controller;
use App\Http\Requests\Notes\UpdateVisitBillingRequest;
use App\Models\Appointment;
use Illuminate\Http\RedirectResponse;

/**
 * What a session is billed as, set beside its note by whoever writes the note: it starts as its type
 * says (booking copies it), and changes when the session did (a shorter session is another code).
 */
class UpdateVisitBillingController extends Controller
{
    public function __invoke(UpdateVisitBillingRequest $request, Appointment $appointment): RedirectResponse
    {
        abort_unless(NoteAuthor::canWrite($request->user(), $appointment), 403, clinic_words('Only the :visit\'s provider says what it is billed as.'));
        $appointment->update($request->billing());

        return back()->with('success', 'Billing saved.');
    }
}
