<?php

namespace App\Models\Concerns;

/**
 * For platform-only tables that clinic requests also read (platform_staff: "show the console link?").
 * Clinic requests can't see these tables, so they always go through the platform console's
 * connection: config('database.platform'), or the default connection when it is empty.
 * Inside the console every model already uses it (EnsurePlatformStaff switches the default).
 */
trait UsesPlatformConnection
{
    public function getConnectionName(): ?string
    {
        return config('database.platform') ?: parent::getConnectionName();
    }
}
