<?php

namespace App\Http\Controllers\Platform;

use App\Actions\Platform\ChangeSubscription;
use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\UpdateSubscriptionRequest;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;

/** Platform → a clinic's subscription, changed by hand. */
class SubscriptionController extends Controller
{
    public function update(UpdateSubscriptionRequest $request, Organization $organization, ChangeSubscription $changeSubscription): RedirectResponse
    {
        $changeSubscription->handle($organization, $request->validated());

        return back()->with('success', 'Subscription saved.');
    }
}
