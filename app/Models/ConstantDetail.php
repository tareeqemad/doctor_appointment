<?php

namespace App\Models;

use Database\Factories\ConstantDetailFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One value of a lookup list, for one organization. */
class ConstantDetail extends Model
{
    /** @use HasFactory<ConstantDetailFactory> */
    use HasFactory;

    protected $fillable = ['organization_id', 'constant_id', 'code', 'name', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Constant, $this> */
    public function constant(): BelongsTo
    {
        return $this->belongsTo(Constant::class);
    }

    /** Values of one list, in display order: ConstantDetail::of('cancellation_reasons') */
    public function scopeOf(Builder $query, string $list): Builder
    {
        return $query
            ->whereRelation('constant', 'code', $list)
            ->orderBy('sort_order')
            ->orderBy('name');
    }
}
