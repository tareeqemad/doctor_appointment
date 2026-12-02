<?php

namespace App\Models;

use App\Enums\MessageKind;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One version of the words the platform suggests for a client message. Never changed: a new version
 * is a new row, and the latest is what every clinic without its own words sends (MessageWords).
 */
class PlatformMessageWording extends Model
{
    use RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'kind' => MessageKind::class,
        ];
    }

    /** The latest version of each kind. */
    public function scopeLatestVersions(Builder $query): Builder
    {
        return $query->whereRaw('version = (SELECT max(p.version) FROM platform_message_wordings p WHERE p.kind = platform_message_wordings.kind)');
    }
}
