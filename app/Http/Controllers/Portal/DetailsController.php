<?php

namespace App\Http\Controllers\Portal;

use App\Actions\Portal\SavePortalDetails;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\SavePortalDetailsRequest;
use App\Models\OrganizationSettings;
use App\Models\PatientAccessGrant;
use App\Support\Patients\ClientForm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

/** A client's own details in the portal: the clinic's form, without what only staff choose; saved straight to their chart. */
class DetailsController extends Controller
{
    /** What the client sees of the staff form (ClientForm): never their provider, guardians or the clinic's other settings. */
    private const LISTS = ['sexes', 'genderIdentities', 'languages', 'phoneTypes', 'relationships', 'states', 'pronouns', 'textsDisclosure', 'emailDisclosure'];

    private const FIELDS = ['first_name', 'middle_name', 'last_name', 'preferred_name', 'pronouns', 'date_of_birth', 'sex_at_birth', 'gender_identity', 'preferred_language', 'phones', 'main', 'address', 'emergency'];

    public function edit(Request $request): Response
    {
        /** @var PatientAccessGrant $grant */
        $grant = $request->attributes->get('portal_grant');
        $form = ClientForm::forClient($grant->patient);
        $address = $grant->email()->first();

        return Inertia::render('portal/Details', [
            'clinic' => OrganizationSettings::current()->messageName(),
            'is_first_time' => $grant->patient->date_of_birth === null,
            'email' => $address?->email,
            'values' => [...Arr::only($form['values'], self::FIELDS), 'emails' => (bool) $address?->can_receive_email],
            ...Arr::only($form, self::LISTS),
        ]);
    }

    public function update(SavePortalDetailsRequest $request, SavePortalDetails $save): RedirectResponse
    {
        $save->handle($request->attributes->get('portal_grant'), $request->validated());

        return to_route('portal.home')->with('success', 'Thank you! Your details are saved.');
    }
}
