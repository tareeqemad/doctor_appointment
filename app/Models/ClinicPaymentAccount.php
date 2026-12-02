<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuditTrail;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;

/**
 * A clinic's own Stripe account: its clients pay into it. The key is encrypted, hidden from every
 * array and page, and never logged.
 */
class ClinicPaymentAccount extends Model
{
    use BelongsToOrganization, RecordsAuditTrail, RecordsAuthors;

    protected $guarded = ['id'];

    protected $hidden = ['secret_key'];

    protected function casts(): array
    {
        return [
            'secret_key' => 'encrypted',
            'is_live' => 'boolean',
            'checked_at' => 'datetime',
            'sync_started_at' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    /** Reading its customers from Stripe now (a job that started in the last half hour). */
    public function isSyncing(): bool
    {
        return $this->sync_started_at !== null && $this->sync_started_at->gt(now()->subMinutes(30)) && ($this->synced_at === null || $this->synced_at->lt($this->sync_started_at));
    }
}
