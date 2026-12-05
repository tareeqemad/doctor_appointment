<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuditTrail;
use App\Models\Concerns\RecordsAuthors;
use App\Support\BlindIndex;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Another person linked to the patient: emergency contact, guardian or guarantor. A guardian of a
 * client under 18 gets the clinic's texts and emails about them, each only once they agreed to it;
 * their number and address are kept with a blind index, so their reply finds the client.
 */
class PatientContact extends Model
{
    use BelongsToOrganization, RecordsAuditTrail, RecordsAuthors;

    /** Who may book or call for a client under 18 (codes in the clinic's contact relationships list). */
    public const GUARDIAN_RELATIONSHIPS = ['parent', 'guardian'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'full_name' => 'encrypted',
            'phone' => 'encrypted',
            'is_emergency_contact' => 'boolean',
            'is_guardian' => 'boolean',
            'is_guarantor' => 'boolean',
            'email' => 'encrypted',
            'texts_agreed_at' => 'datetime',
            'emails_agreed_at' => 'datetime',
        ];
    }

    /** The number, in E.164, with its blind index kept in sync. */
    protected function phone(): Attribute
    {
        return Attribute::set(fn (?string $value) => [
            'phone' => $value === null ? null : encrypt(BlindIndex::normalizePhone($value), false),
            'phone_hash' => $value === null ? null : BlindIndex::phone($value, $this->organization_id),
        ]);
    }

    /** The address, lowercase, with its blind index kept in sync. */
    protected function email(): Attribute
    {
        return Attribute::set(fn (?string $value) => [
            'email' => $value === null ? null : encrypt(Str::lower(trim($value)), false),
            'email_hash' => $value === null ? null : BlindIndex::email($value, $this->organization_id),
        ]);
    }

    /** They agreed to the clinic's texts, and have a number for them. */
    public function takesTexts(): bool
    {
        return $this->texts_agreed_at !== null && $this->phone !== null;
    }

    public function takesEmails(): bool
    {
        return $this->emails_agreed_at !== null && $this->email !== null;
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}
