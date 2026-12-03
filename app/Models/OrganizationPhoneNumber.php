<?php

namespace App\Models;

use App\Enums\NumberRegistration;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use App\Support\Database\CorePkg;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A clinic phone number. A call or text to it tells us which clinic (and site) it is for. */
class OrganizationPhoneNumber extends Model
{
    use BelongsToOrganization, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'can_receive_calls' => 'boolean',
            'can_receive_sms' => 'boolean',
            'is_active' => 'boolean',
            'registration' => NumberRegistration::class,
        ];
    }

    /** The clinic a number belongs to (before any clinic is known: CorePkg::tenantForInboundNumber), or null. */
    public static function clinicOf(string $number): ?int
    {
        return CorePkg::tenantForInboundNumber($number)?->organization_id;
    }

    /**
     * NULL = the whole clinic.
     *
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /** @return HasMany<AgentConversation, $this> */
    public function agentConversations(): HasMany
    {
        return $this->hasMany(AgentConversation::class);
    }
}
