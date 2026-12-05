<?php

namespace App\Http\Controllers\Notes;

use App\Actions\Billing\OrderSessionDiagnoses;
use App\Actions\Notes\NoteAuthor;
use App\Http\Controllers\Controller;
use App\Http\Requests\Notes\OrderVisitDiagnosesRequest;
use App\Models\Appointment;
use Illuminate\Http\RedirectResponse;

/**
 * Which diagnoses a session addressed and in what order (A to D), chosen beside its note by whoever writes
 * the note, even after it is signed. Its superbill lines point at them in this order.
 */
class OrderVisitDiagnosesController extends Controller
{
    public function __invoke(OrderVisitDiagnosesRequest $request, Appointment $appointment, OrderSessionDiagnoses $orderSessionDiagnoses): RedirectResponse
    {
        abort_unless(NoteAuthor::canWrite($request->user(), $appointment), 403, clinic_words('Only the :visit\'s provider chooses its diagnoses.'));
        $orderSessionDiagnoses->handle($appointment, $request->diagnosisIds());

        return back()->with('success', 'Diagnoses saved.');
    }
}
