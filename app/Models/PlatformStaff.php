<?php

namespace App\Models;

use App\Enums\PlatformRole;
use App\Models\Concerns\RecordsAuthors;
use App\Models\Concerns\UsesPlatformConnection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A user who works for the platform (not for a clinic) and can open the platform console. */
class PlatformStaff extends Model
{
    use RecordsAuthors, UsesPlatformConnection;

    protected $table = 'platform_staff';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'role' => PlatformRole::class,
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
