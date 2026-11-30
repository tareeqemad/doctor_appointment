<?php

namespace App\Models;

use App\Support\BlindIndex;
use Database\Factories\PatientPhoneFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A patient's phone number, encrypted at rest and searchable by number_hash. */
class PatientPhone extends Model
{
    /** @use HasFactory<PatientPhoneFactory> */
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'patient_id',
        'phone_type',
        'number',
        'is_primary',
        'can_receive_sms',
    ];

    protected function casts(): array
    {
        return [
            'number' => 'encrypted',
            'is_primary' => 'boolean',
            'can_receive_sms' => 'boolean',
        ];
    }

    /** Setting the number stores it in E.164 and keeps the blind index in sync. */
    protected function number(): Attribute
    {
        return Attribute::set(fn (string $value) => [
            'number' => encrypt(BlindIndex::normalizePhone($value), false),
            'number_hash' => BlindIndex::phone($value),
        ]);
    }

    /** "+15550101234" → "(555) 010-1234" for US numbers. */
    protected function formatted(): Attribute
    {
        return Attribute::get(function (): string {
            $number = (string) $this->number;

            return preg_match('/^\+1(\d{3})(\d{3})(\d{4})$/', $number, $parts)
                ? "({$parts[1]}) {$parts[2]}-{$parts[3]}"
                : $number;
        });
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}
