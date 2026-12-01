<?php

namespace App\Models;

use App\Enums\SubscriptionStatus;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Database\Factories\SubscriptionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A clinic's plan over time. At most one per clinic is not cancelled. */
class Subscription extends Model
{
    /** @use HasFactory<SubscriptionFactory> */
    use BelongsToOrganization, HasFactory, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => SubscriptionStatus::class,
            'trial_ends_on' => 'date',
            'current_period_starts_on' => 'date',
            'current_period_ends_on' => 'date',
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Plan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /** The plan's price for its seats: what the clinic pays once it is paying. */
    public function listPriceCents(): int
    {
        return $this->provider_seats * $this->plan->price_per_provider_cents;
    }

    /** What the clinic pays per month now (0 while trialing, paused or cancelled). */
    public function monthlyRevenueCents(): int
    {
        return in_array($this->status, SubscriptionStatus::paying(), true) ? $this->listPriceCents() : 0;
    }
}
