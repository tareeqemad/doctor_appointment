<?php

namespace App\Models;

use App\Enums\Feature;
use App\Models\Concerns\RecordsAuthors;
use Database\Factories\PlanFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** What the platform sells: a price per provider per month and what it includes. */
class Plan extends Model
{
    /** @use HasFactory<PlanFactory> */
    use HasFactory, RecordsAuthors;

    /** The terms a subscription is sold on; fixed once a clinic subscribes (platform_pkg.plans_lock_prices_in_use). */
    public const array PRICE_TERMS = ['price_per_provider_cents', 'included_ai_minutes', 'included_sms_segments', 'ai_minute_overage_cents', 'sms_segment_overage_cents'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<PlanFeature, $this> */
    public function features(): HasMany
    {
        return $this->hasMany(PlanFeature::class);
    }

    /** @return HasMany<Subscription, $this> */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /** Any clinic, current or past, subscribed to it: the price terms can no longer change. */
    public function hasPricesLocked(): bool
    {
        return $this->subscriptions()->exists();
    }

    public function includes(Feature $feature): bool
    {
        return $this->features->contains('feature', $feature);
    }
}
