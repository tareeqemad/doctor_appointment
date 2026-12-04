<?php

namespace App\Http\Controllers\Portal;

use App\Actions\Portal\AcceptPortalInvite;
use App\Actions\Portal\SignInToPortal;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\AcceptPortalInviteRequest;
use App\Models\OrganizationSettings;
use App\Models\PatientAccessToken;
use App\Models\PatientAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The link in a portal invitation (/portal/invite/{token}): a new client chooses a password and agrees to
 * the terms; a client who already has an account (another clinic invited them too) signs in to it and
 * adds this clinic. The link works once (AcceptPortalInvite).
 */
class InvitationController extends Controller
{
    public function show(Request $request): Response
    {
        $link = $this->link($request);
        $address = $link->grant->email->email;
        $account = PatientAccount::withEmail($address)->first();
        $signedIn = $request->user('portal');

        $step = match (true) {
            $account === null => $signedIn ? 'signed_in_elsewhere' : 'new',
            $signedIn?->is($account) => 'add',
            $signedIn !== null => 'signed_in_elsewhere',
            default => 'sign_in',
        };
        if ($step === 'sign_in') {   // back here once they're in, to add the clinic
            $request->session()->put(SignInToPortal::NEXT, $request->url());
        }

        return Inertia::render('portal/Invitation', [
            'token' => $request->route('token'),
            'clinic' => OrganizationSettings::for($link->organization_id)->messageName(),
            'first_name' => $link->patient->preferred_name ?: $link->patient->first_name,
            'email' => $address,
            'step' => $step,
            'terms' => AcceptPortalInvite::TERMS,
        ]);
    }

    public function store(AcceptPortalInviteRequest $request, AcceptPortalInvite $accept, SignInToPortal $signIn): RedirectResponse
    {
        $account = $accept->handle($this->link($request), $request->user('portal'), $request->validated('password'));
        $request->session()->put('portal.grant_id', $this->link($request)->patient_access_grant_id);   // open the clinic just added

        return $request->user('portal')
            ? to_route('portal.home')->with('success', 'Done: you can see this clinic in your portal now.')
            : $signIn->handle($request, $account)->with('success', 'Welcome! Your account is ready.');
    }

    private function link(Request $request): PatientAccessToken
    {
        return $request->attributes->get('patient_link')->loadMissing('grant.email');
    }
}
