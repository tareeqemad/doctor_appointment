<?php

namespace App\Models;

use App\Enums\TextingStatus;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuditTrail;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A clinic's own account at its texting provider (Twilio): its texts go from it and are billed to it.
 * The auth token is encrypted, hidden from every array and page, and never logged.
 */
class ClinicMessagingAccount extends Model
{
    use BelongsToOrganization, RecordsAuditTrail, RecordsAuthors;

    protected $guarded = ['id'];

    protected $hidden = ['auth_token'];

    protected function casts(): array
    {
        return [
            'auth_token' => 'encrypted',
            'status' => TextingStatus::class,
            'checked_at' => 'datetime',
            'baa_confirmed_at' => 'datetime',
        ];
    }

    /**
     * Whether this clinic's texts go out now. With the 'log' driver (development, tests) every clinic
     * "texts" (into the log); otherwise only one whose own account is on.
     */
    public static function canText(int $organizationId): bool
    {
        return config('services.sms.driver') === 'log'
            || self::where('organization_id', $organizationId)->where('status', TextingStatus::On)->exists();
    }

    /** @return BelongsTo<ClinicPhoneNumber, $this> the number texts go from */
    public function phoneNumber(): BelongsTo
    {
        return $this->belongsTo(ClinicPhoneNumber::class);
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

    /** The provider stopped sending: texts wait for it, the clinic is told why. */
    public function pause(string $reason): void
    {
        $this->update(['status' => TextingStatus::Paused, 'paused_reason' => mb_substr($reason, 0, 200)]);
    }
}
