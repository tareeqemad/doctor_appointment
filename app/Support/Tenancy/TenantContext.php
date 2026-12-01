<?php

namespace App\Support\Tenancy;

use Illuminate\Support\Facades\DB;

/**
 * The organization the current request works for. Set once per request by
 * ResolveOrganization; read it with tenant_id().
 */
class TenantContext
{
    public ?int $organizationId = null;

    /** Work for this organization: Eloquent's scopes and Postgres RLS (app.organization_id). */
    public function enter(int $organizationId): void
    {
        $this->organizationId = $organizationId;
        DB::select('SELECT set_config(?, ?, false)', [RowLevelSecurity::SETTING, (string) $organizationId]);
    }
}
