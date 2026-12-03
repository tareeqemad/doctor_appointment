<?php

namespace App\Models;

use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A line of care (behavioral health, eye care, cardiology...), shared by every clinic. A clinic offers some
 * (organization_specialties); a sensitive one keeps its clinical records to its own clinicians.
 */
class Specialty extends Model
{
    use RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_sensitive' => 'boolean',
        ];
    }

    /**
     * The specialties the current clinic offers.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOffered(Builder $query): Builder
    {
        return $query->whereIn('id', OrganizationSpecialty::query()->select('specialty_id'));
    }

    /** The id of a specialty by its code (setup, seeders and tests). */
    public static function idFor(string $code): int
    {
        return (int) static::query()->where('code', $code)->value('id');
    }
}
