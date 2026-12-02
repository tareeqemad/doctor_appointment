<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuditTrail;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A customer in the clinic's Stripe account, the card they saved there, and the client they are. */
class PaymentCustomer extends Model
{
    use BelongsToOrganization, RecordsAuditTrail, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'name' => 'encrypted',
            'email' => 'encrypted',
            'is_ignored' => 'boolean',
            'synced_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** Not linked to a client, and not set aside: for the clinic to match by hand. */
    public function scopeUnmatched(Builder $query): Builder
    {
        return $query->whereNull('patient_id')->where('is_ignored', false);
    }

    /** "Visa ···· 4242, expires 08/27"; null: no card saved. */
    public function card(): ?string
    {
        return $this->card_last4 === null ? null
            : self::cardLabel($this->card_brand, $this->card_last4).($this->card_exp_month ? sprintf(', expires %02d/%02d', $this->card_exp_month, $this->card_exp_year % 100) : '');
    }

    /** "Visa ···· 4242": a card as every screen names it. */
    public static function cardLabel(?string $brand, string $last4): string
    {
        return ucfirst($brand ?? 'card')." ···· {$last4}";
    }

    public function hasExpiredCard(): bool
    {
        return $this->card_exp_year !== null && now()->greaterThan(now()->setDate($this->card_exp_year, $this->card_exp_month, 1)->endOfMonth());
    }
}
