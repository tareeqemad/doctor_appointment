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

    protected $fillable = ['code', 'name', 'description'];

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
