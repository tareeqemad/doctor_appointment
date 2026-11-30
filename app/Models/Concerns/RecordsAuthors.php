<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Fills created_by_user_id / updated_by_user_id with the signed-in user (NULL for the AI agent,
 * jobs and imports). created_at / updated_at come from the database clock.
 */
trait RecordsAuthors
{
    protected static function bootRecordsAuthors(): void
    {
        static::creating(function (Model $model) {
            $model->created_by_user_id ??= auth()->id();
            $model->updated_by_user_id ??= $model->created_by_user_id;
        });

        static::updating(function (Model $model) {
            $model->updated_by_user_id = auth()->id();
        });
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }
}
