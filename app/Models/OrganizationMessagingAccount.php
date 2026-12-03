<?php

namespace App\Models;

use App\Enums\ConnectionStatus;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuditTrail;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A clinic's own account at its texting provider (Twilio): its texts go from it and are billed to it.
 * The auth token is encrypted, hidden from every array and page, and never logged.
 */
class OrganizationMessagingAccount extends Model
{
    use BelongsToOrganization, RecordsAuditTrail, RecordsAuthors;

    protected $guarded = ['id'];

    protected $hidden = ['auth_token'];

    protected function casts(): array
    {
        return [
            'auth_token' => 'encrypted',
            'status' => ConnectionStatus::class,
            'checked_at' => 'datetime',
            'baa_confirmed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<OrganizationPhoneNumber, $this> the number texts go from */
    public function phoneNumber(): BelongsTo
    {
        return $this->belongsTo(OrganizationPhoneNumber::class, 'organization_phone_number_id');
    }

    /** @return BelongsTo<User, $this> */
    public function baaConfirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'baa_confirmed_by_user_id');
    }

    /** "AC…7f3a": enough to tell accounts apart, never the whole id on a page. */
    public function maskedSid(): string
    {
        return 'AC…'.substr($this->account_sid, -4);
    }
}
