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

    public function includes(Feature $feature): bool
    {
        return $this->features->contains('feature', $feature);
    }
}
