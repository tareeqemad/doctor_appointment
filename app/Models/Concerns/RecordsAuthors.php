<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Who created and who last changed a row. The database fills both from the acting user
 * (core_pkg.set_authors, core_pkg.current_user_id; NULL for the AI agent, jobs and imports), as it
 * fills created_at / updated_at from its clock, so a saved model shows them after refresh().
 */
trait RecordsAuthors
{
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
