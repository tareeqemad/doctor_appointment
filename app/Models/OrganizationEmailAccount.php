<?php

namespace App\Models;

use App\Enums\ConnectionStatus;
use App\Enums\MailboxSignIn;
use App\Enums\SmtpSecurity;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuditTrail;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A clinic's own mailbox, which its emails to clients go from (Settings → Email): sent through its
 * provider, kept in its Sent folder, answered to it. The password or token is encrypted, hidden from
 * every array and page, and never logged.
 */
class OrganizationEmailAccount extends Model
{
    use BelongsToOrganization, RecordsAuditTrail, RecordsAuthors;

    protected $guarded = ['id'];

    protected $hidden = ['secret', 'access_token'];

    protected function casts(): array
    {
        return [
            'sign_in' => MailboxSignIn::class,
            'smtp_security' => SmtpSecurity::class,
            'smtp_port' => 'integer',
            'secret' => 'encrypted',
            'access_token' => 'encrypted',
            'access_token_expires_at' => 'datetime',
            'status' => ConnectionStatus::class,
            'checked_at' => 'datetime',
            'baa_confirmed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function baaConfirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'baa_confirmed_by_user_id');
    }

    /** "Calm Mind <hello@calmmind.com>", as clients see it. */
    public function from(): string
    {
        return "{$this->sender_name} <{$this->address}>";
    }
}
