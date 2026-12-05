<?php

namespace App\Http\Controllers\Notes;

use App\Actions\Billing\BillSession;
use App\Actions\Notes\NoteAuthor;
use App\Http\Controllers\Controller;
use App\Http\Requests\Notes\UpdateVisitBillingRequest;
use App\Models\Appointment;
use Illuminate\Http\RedirectResponse;

/**
 * What a session is billed as, set beside its note by whoever writes the note: it starts as its type
 * says (the database copies it at booking), and changes when the session did (a shorter session is
 * another code, an add-on joins it).
 */
class UpdateVisitBillingController extends Controller
{
    public function __invoke(UpdateVisitBillingRequest $request, Appointment $appointment, BillSession $billSession): RedirectResponse
    {
        abort_unless(NoteAuthor::canWrite($request->user(), $appointment), 403, clinic_words('Only the :visit\'s provider says what it is billed as.'));
        $billSession->handle($appointment, $request->procedures());

        return back()->with('success', 'Billing saved.');
    }
}
