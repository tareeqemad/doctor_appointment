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

    /**
     * Do $work as this organization, then go back to how it was: the platform console acting for one
     * clinic (its queries, rules and audit trail are that clinic's while it does).
     *
     * @template T
     *
     * @param  \Closure(): T  $work
     * @return T
     */
    public function within(int $organizationId, \Closure $work): mixed
    {
        $before = $this->organizationId;
        $this->enter($organizationId);
        try {
            return $work();
        } finally {
            $before === null ? $this->leave() : $this->enter($before);
        }
    }

    /** No organization: the platform console's own work. */
    public function leave(): void
    {
        $this->organizationId = null;
        DB::select('SELECT set_config(?, ?, false)', [RowLevelSecurity::SETTING, '']);
    }
}
