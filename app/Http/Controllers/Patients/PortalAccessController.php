<?php

namespace App\Http\Controllers\Patients;

use App\Actions\Portal\InviteToPortal;
use App\Enums\GrantStatus;
use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Models\PatientAccessGrant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/** A client's portal access, from their chart: invited (or sent again), or turned off. */
class PortalAccessController extends Controller
{
    public function store(Patient $patient, InviteToPortal $invite): RedirectResponse
    {
        $grant = $invite->handle($patient);

        return back()->with('success', "Invitation sent to {$grant->email->email}. The link works for ".InviteToPortal::INVITE_DAYS.' days.');
    }

    /** Turned off: they can't sign in to this clinic any more (their account and what they entered stay). */
    public function destroy(Patient $patient): RedirectResponse
    {
        DB::transaction(function () use ($patient) {
            $grant = PatientAccessGrant::where('patient_id', $patient->id)->live()->lockForUpdate()->firstOrFail();
            $grant->update(['status' => GrantStatus::Revoked, 'revoked_at' => now()]);
            $grant->invitations()->whereNull('revoked_at')->update(['revoked_at' => now()]);
        });

        return back()->with('success', 'Portal access turned off.');
    }
}
