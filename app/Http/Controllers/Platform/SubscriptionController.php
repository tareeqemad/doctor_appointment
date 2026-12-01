<?php

namespace App\Http\Controllers\Platform;

use App\Enums\SubscriptionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\UpdateSubscriptionRequest;
use App\Models\Organization;
use App\Models\Subscription;
use Illuminate\Http\RedirectResponse;

/**
 * Changes a clinic's subscription by hand (until Stripe Billing is connected and does it).
 * A clinic whose subscription was cancelled gets a new one; the cancelled one stays as history.
 */
class SubscriptionController extends Controller
{
    public function update(UpdateSubscriptionRequest $request, Organization $organization): RedirectResponse
    {
        $data = $request->validated();
        $status = SubscriptionStatus::from($data['status']);

        $subscription = $organization->currentSubscription ?? new Subscription([
            'organization_id' => $organization->id,
            'current_period_starts_on' => today(),
        ]);

        $subscription->fill([
            'plan_id' => $data['plan_id'],
            'status' => $status,
            'provider_seats' => $data['provider_seats'],
            'trial_ends_on' => $status === SubscriptionStatus::Trialing ? $data['trial_ends_on'] : $subscription->trial_ends_on,
            'current_period_ends_on' => $data['current_period_ends_on'],
            'cancelled_at' => $status === SubscriptionStatus::Cancelled ? now() : null,
            'cancellation_reason' => $status === SubscriptionStatus::Cancelled ? $data['cancellation_reason'] : null,
        ])->save();

        return back()->with('success', 'Subscription saved.');
    }
}
