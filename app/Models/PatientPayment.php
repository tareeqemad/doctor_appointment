<?php

namespace App\Models;

use App\Enums\PatientPaymentStatus;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasPublicUlid;
use App\Models\Concerns\RecordsAuditTrail;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A charge on a client's saved card (ChargeClient): how much, for which session, what Stripe answered, who charged it. */
class PatientPayment extends Model
{
    use BelongsToOrganization, HasPublicUlid, RecordsAuditTrail, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => PatientPaymentStatus::class,
        ];
    }

    /** The card it was charged on, as it was ("Visa ···· 4242"). */
    public function card(): ?string
    {
        return $this->card_last4 === null ? null : PaymentCustomer::cardLabel($this->card_brand, $this->card_last4);
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** @return BelongsTo<Appointment, $this> */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /** @return BelongsTo<PaymentCustomer, $this> */
    public function paymentCustomer(): BelongsTo
    {
        return $this->belongsTo(PaymentCustomer::class);
    }
}
