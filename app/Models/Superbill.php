<?php

namespace App\Models;

use App\Enums\SuperbillStatus;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasPublicUlid;
use App\Models\Concerns\RecordsAuditTrail;
use App\Models\Concerns\RecordsAuthors;
use Database\Factories\SuperbillFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A superbill: issued once from its snapshot (everything it prints, as it was), then only shared with the
 * client or voided. The database refuses any other change (RowLevelSecurity::appendOnly).
 */
class Superbill extends Model
{
    /** @use HasFactory<SuperbillFactory> */
    use BelongsToOrganization, HasFactory, HasPublicUlid, RecordsAuditTrail, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'status' => SuperbillStatus::class,
            'snapshot' => 'encrypted:array',
            'shared_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    /** As printed: SB-0007. */
    public function number(): string
    {
        return 'SB-'.str_pad((string) $this->superbill_number, 4, '0', STR_PAD_LEFT);
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** @return BelongsTo<Provider, $this> */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /** @return HasMany<SuperbillLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(SuperbillLine::class);
    }

    /** @return HasMany<SuperbillDiagnosis, $this> A to L, in order */
    public function diagnoses(): HasMany
    {
        return $this->hasMany(SuperbillDiagnosis::class)->orderBy('position');
    }

    /** @return BelongsTo<User, $this> */
    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by_user_id');
    }
}
