<?php

namespace App\Models\Concerns;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * For every tenant-owned model (a table with organization_id):
 *  - queries only see the current organization's rows (when one is set, see tenant_id())
 *  - new rows get the current organization automatically
 *
 * Postgres RLS and composite foreign keys enforce the same rule in the database.
 */
trait BelongsToOrganization
{
    protected static function bootBelongsToOrganization(): void
    {
        static::addGlobalScope('organization', function (Builder $query) {
            if (tenant_id() !== null) {
                $query->where($query->qualifyColumn('organization_id'), tenant_id());
            }
        });

        static::creating(function (Model $model) {
            $model->organization_id ??= tenant_id();
        });
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
