<?php

namespace App\Models;

use App\Models\Concerns\Filterable;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A lookup list, e.g. "cancellation_reasons". Its values are ConstantDetail rows. */
class Constant extends Model
{
    use Filterable, RecordsAuthors;

    /**
     * Lists whose code is a standard code the clinic types (a CPT code is billed as itself), not one made
     * from the name: the format it must have, and how the form explains it.
     *
     * @var array<string, array{pattern: string, label: string, example: string}>
     */
    public const ENTERED_CODES = [
        // CPT (90837, 0591T, 1234F) or HCPCS Level II (H0004, G0444)
        'procedure_codes' => ['pattern' => '/^(\d{4}[0-9FTU]|[A-Z]\d{4})$/', 'label' => 'CPT or HCPCS code', 'example' => '90785'],
    ];

    /**
     * Procedure codes that are add-ons by CPT's own definition: billed only beside a main code (90785 with
     * 90837), never a session's first code nor a visit type's. A CPT fact, not a clinic's choice; the database
     * holds the same list in its checks (appointment_types, appointment_procedures).
     *
     * @var list<string>
     */
    public const ADD_ON_PROCEDURE_CODES = ['90785', '90833', '90836', '90838', '90840'];

    protected $fillable = ['code', 'name', 'description'];

    /** The add-on codes as an SQL list ('90785', '90833', ...), for the database checks that hold them. */
    public static function addOnCodesSql(): string
    {
        return implode(', ', array_map(fn (string $code) => "'{$code}'", self::ADD_ON_PROCEDURE_CODES));
    }

    /**
     * How a value's code is typed in this list, or null when it is made from the name.
     *
     * @return array{pattern: string, label: string, example: string}|null
     */
    public function enteredCode(): ?array
    {
        return self::ENTERED_CODES[$this->code] ?? null;
    }

    /** @return HasMany<ConstantDetail, $this> */
    public function details(): HasMany
    {
        return $this->hasMany(ConstantDetail::class);
    }
}
