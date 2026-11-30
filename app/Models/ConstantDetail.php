<?php

namespace App\Models;

use App\Models\Concerns\RecordsAuthors;
use Database\Factories\ConstantDetailFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One value of a lookup list, for one organization. */
class ConstantDetail extends Model
{
    /** @use HasFactory<ConstantDetailFactory> */
    use HasFactory, RecordsAuthors;

    protected $fillable = ['organization_id', 'constant_id', 'code', 'name', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<Constant, $this> */
    public function constant(): BelongsTo
    {
        return $this->belongsTo(Constant::class);
    }

    /** A value of the current organization by its list and code, or 404. */
    public static function findInList(Constant $constant, string $code): self
    {
        return self::of($constant->code)->where('code', $code)->firstOrFail();
    }

    /** Values of one list for the current organization, in display order: ConstantDetail::of('cancellation_reasons') */
    public function scopeOf(Builder $query, string $list): Builder
    {
        return $query
            ->where('organization_id', tenant_id())
            ->whereRelation('constant', 'code', $list)
            ->orderBy('sort_order')
            ->orderBy('name');
    }
}
