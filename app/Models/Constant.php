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

    protected $fillable = ['code', 'name', 'description'];

    /** @return HasMany<ConstantDetail, $this> */
    public function details(): HasMany
    {
        return $this->hasMany(ConstantDetail::class);
    }
}
