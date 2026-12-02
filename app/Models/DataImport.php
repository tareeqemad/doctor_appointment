<?php

namespace App\Models;

use App\Enums\ImportEntity;
use App\Enums\ImportStatus;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One file imported from a clinic's old program. */
class DataImport extends Model
{
    use BelongsToOrganization, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'entity' => ImportEntity::class,
            'status' => ImportStatus::class,
            'settings' => 'array',
            'file_path' => 'encrypted',   // a file's name can be a client's
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /** A client list is checked once its column matching is kept: what's imported is what was checked. */
    public function isChecked(): bool
    {
        return isset($this->settings['mapping']);
    }

    /** @return HasMany<DataImportRow, $this> */
    public function rows(): HasMany
    {
        return $this->hasMany(DataImportRow::class)->orderBy('source_row_number');
    }
}
