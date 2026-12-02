<?php

namespace App\Models;

use App\Enums\ImportEntity;
use App\Enums\ImportRowStatus;
use App\Enums\ImportStatus;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Builder;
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

    /** Its check has run to the end since it last started: what's imported or booked is what was checked. */
    public function isChecked(): bool
    {
        return isset($this->settings['checked_at']) && $this->status !== ImportStatus::Validating;
    }

    /**
     * Its check starts (in the background, RunImportCheck): only one at a time, never while it imports.
     * What it was decided before no longer counts until this one is done.
     *
     * @param  array<string, mixed>  $settings  kept with it (a client list's column matching)
     */
    public function startChecking(array $settings = []): bool
    {
        $kept = collect([...($this->settings ?? []), ...$settings])->except(['checked_at', 'check_stopped'])->put('done_rows', 0)->all();
        $started = self::whereKey($this->id)->whereNotIn('status', [ImportStatus::Validating, ImportStatus::Importing])
            ->update(['status' => ImportStatus::Validating, 'settings' => json_encode($kept)]);

        if ($started === 1) {
            $this->refresh();
        }

        return $started === 1;
    }

    /** How many rows the running step (its check, import or booking) has done: the page shows how far it is. */
    public function progress(int $rows): void
    {
        $this->update(['settings' => [...$this->settings, 'done_rows' => $rows]]);
    }

    /**
     * How far the running import or booking is: the rows it has done, of those it set out to do (the ones
     * done, and the ones still ready).
     *
     * @return array{done: int, of: int}
     */
    public function stepProgress(): array
    {
        $done = $this->settings['done_rows'] ?? 0;

        return ['done' => $done, 'of' => $done + $this->rows()->where('status', ImportRowStatus::Pending)->count()];
    }

    /** @param  array<string, mixed>  $summary  what the check found, kept to show without reading every row again */
    public function doneChecking(array $summary = []): void
    {
        $this->update(['status' => $this->afterCheck(), 'settings' => [...collect($this->settings)->except('done_rows')->all(), ...$summary, 'checked_at' => now()->toIso8601String()]]);
    }

    /** A check that stopped decides nothing: the page says so, and Check runs it again. */
    public function stopChecking(): void
    {
        $this->update(['status' => $this->afterCheck(), 'settings' => [...collect($this->settings)->except('done_rows')->all(), 'check_stopped' => true]]);
    }

    /** Back to where a check leaves it: ready to import, or (a calendar some of whose sessions came over) done for those. */
    private function afterCheck(): ImportStatus
    {
        return $this->rows()->where('status', ImportRowStatus::Imported)->exists() ? ImportStatus::Done : ImportStatus::Mapping;
    }

    /** A check, import or booking that hasn't moved for this long has stopped (a running one reports every few hundred rows). */
    public const STALLED_AFTER_MINUTES = 15;

    /** Imports that stopped (failed), or that say they are running but haven't moved for a while: someone should look. */
    public function scopeStuck(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->where('status', ImportStatus::Failed)
            // updated_at is the database's clock (a trigger sets it), so it is compared with that clock
            ->orWhere(fn (Builder $running) => $running->whereIn('status', [ImportStatus::Validating, ImportStatus::Importing])->whereRaw('updated_at < now() - make_interval(mins => ?)', [self::STALLED_AFTER_MINUTES])));
    }

    /** @return HasMany<DataImportRow, $this> */
    public function rows(): HasMany
    {
        return $this->hasMany(DataImportRow::class)->orderBy('source_row_number');
    }
}
