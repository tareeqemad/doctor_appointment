<?php

namespace App\Http\Controllers\Patients;

use App\Actions\Clients\ReachOutToClient;
use App\Http\Controllers\Controller;
use App\Http\Requests\Patients\ReachOutToClientRequest;
use App\Models\OrganizationSettings;
use App\Models\Patient;
use Illuminate\Http\RedirectResponse;

/** Patients → Journey → Reach out: the client goes to the inbox (Call back) to call or text. */
class ReachOutToClientController extends Controller
{
    public function __invoke(ReachOutToClientRequest $request, Patient $patient, ReachOutToClient $reachOut): RedirectResponse
    {
        $stage = $request->stage();
        abort_unless($stage->apply(Patient::query(), OrganizationSettings::current()->follow_up_after_days)->whereKey($patient->id)->exists(), 409, "They aren't {$stage->label()} any more.");
        $result = $reachOut->handle($patient, $stage);

        return back()->with('success', $result['is_new'] ? "{$patient->full_name} is in the inbox to call or text (Call back)." : "{$patient->full_name} is already in the inbox.");
    }
}
