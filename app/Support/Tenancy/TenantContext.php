<?php

namespace App\Support\Tenancy;

/**
 * The organization the current request works for. Set once per request by
 * ResolveOrganization; read it with tenant_id().
 */
class TenantContext
{
    public ?int $organizationId = null;
}
