<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Database\Factories\PayerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An insurance company. */
class Payer extends Model
{
    /** @use HasFactory<PayerFactory> */
    use BelongsToOrganization, HasFactory, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsToMany<Provider, $this> */
    public function providers(): BelongsToMany
    {
        return $this->belongsToMany(Provider::class)->using(PayerProvider::class)->withPivot('location_id', 'is_in_network', 'starts_on', 'ends_on')->withTimestamps();
    }

    /** @return HasMany<InsurancePolicy, $this> */
    public function insurancePolicies(): HasMany
    {
        return $this->hasMany(InsurancePolicy::class);
    }
}
