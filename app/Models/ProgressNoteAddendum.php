<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuditTrail;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Something added to a signed note later (append-only): who and when are its author columns. */
class ProgressNoteAddendum extends Model
{
    use BelongsToOrganization, RecordsAuditTrail, RecordsAuthors;

    protected $table = 'progress_note_addenda';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['body' => 'encrypted'];
    }

    /** @return BelongsTo<ProgressNote, $this> */
    public function note(): BelongsTo
    {
        return $this->belongsTo(ProgressNote::class, 'progress_note_id');
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
