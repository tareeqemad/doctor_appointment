<?php

namespace App\Models;

use App\Enums\SubscriptionStatus;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One state a subscription was in, from when (status, plan, seats). Written only by the database
 * (platform_pkg.subscriptions_history), never edited: the platform's revenue over time is read from these.
 */
class SubscriptionChange extends Model
{
    use BelongsToOrganization;

    public const UPDATED_AT = null;

    public const CREATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => SubscriptionStatus::class,
            'provider_seats' => 'integer',
            'changed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Subscription, $this> */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    /** @return BelongsTo<Plan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /** What the clinic paid a month while in this state (its plan's price never changes once used). */
    public function monthlyRevenueCents(): int
    {
        return in_array($this->status, SubscriptionStatus::paying(), true) ? $this->provider_seats * $this->plan->price_per_provider_cents : 0;
    }
}
