<?php

namespace App\Models;

use App\Enums\StripePermission;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuditTrail;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Model;

/**
 * A clinic's own Stripe account: its clients pay into it. The key is encrypted, hidden from every
 * array and page, and never logged. What the key may not do is checked daily (CheckPayments).
 */
class OrganizationPaymentAccount extends Model
{
    use BelongsToOrganization, RecordsAuditTrail, RecordsAuthors;

    protected $guarded = ['id'];

    protected $hidden = ['secret_key'];

    /** As the database defaults it: the key lacks nothing until a check says so. */
    protected $attributes = ['missing_permissions' => '[]'];

    protected function casts(): array
    {
        return [
            'secret_key' => 'encrypted',
            'is_live' => 'boolean',
            'sync_started_at' => 'datetime',
            'synced_at' => 'datetime',
            'missing_permissions' => AsEnumCollection::of(StripePermission::class),
            'checked_at' => 'datetime',
        ];
    }

    /** The key lacks this permission, as last checked. */
    public function lacks(StripePermission $permission): bool
    {
        return $this->missing_permissions->contains($permission);
    }

    /** Reading its customers from Stripe now (a job that started in the last half hour). */
    public function isSyncing(): bool
    {
        return $this->sync_started_at !== null && $this->sync_started_at->gt(now()->subMinutes(30)) && ($this->synced_at === null || $this->synced_at->lt($this->sync_started_at));
    }
}
