<?php

namespace App\Actions\Platform;

use App\Enums\SubscriptionStatus;
use App\Models\Organization;
use App\Models\Subscription;

/**
 * Changes a clinic's subscription by hand (until Stripe Billing is connected and does it). The one
 * place a subscription moves between states. A clinic whose subscription was cancelled gets a new
 * one; the cancelled one stays as history.
 */
class ChangeSubscription
{
    /**
     * @param  array{plan_id: int, status: string, provider_seats: int, trial_ends_on: ?string, current_period_ends_on: string, cancellation_reason: ?string}  $data
     */
    public function handle(Organization $organization, array $data): Subscription
    {
        $status = SubscriptionStatus::from($data['status']);
        $isCancelled = $status === SubscriptionStatus::Cancelled;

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
            'cancelled_at' => $isCancelled ? now() : null,
            'cancellation_reason' => $isCancelled ? $data['cancellation_reason'] : null,
        ])->save();

        return $subscription;
    }
}
