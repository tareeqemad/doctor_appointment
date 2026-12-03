<?php

namespace App\Actions\Settings;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Models\AuditLog;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves one section of Settings (a few fields of OrganizationSettings, or of the clinic itself) and keeps
 * its history: who changed what, from which value to which (settings are not patient data, so the
 * values are kept, encrypted like every audit entry; a secret field shows as hidden).
 *
 * Two admins on the same section: the page sends the version it was opened with (a hash of the
 * section's values only, so a change elsewhere is no conflict); if someone saved the section since,
 * nothing is saved and the person is told who changed it and when.
 */
class SaveSettings
{
    public function __construct(private RecordAuditEvent $recordAuditEvent) {}

    /**
     * @param  array<string, mixed>  $values  the section's fields, validated
     * @param  list<string>  $secret  fields whose values the history must not show
     */
    public function handle(Model $record, array $values, string $seenVersion, array $secret = []): Model
    {
        return DB::transaction(function () use ($record, $values, $seenVersion, $secret) {
            $record = $record->newQuery()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
            $fields = array_keys($values);

            if (! hash_equals(self::version($record, $fields), $seenVersion)) {
                $last = self::history($record, $fields)->first();
                throw ValidationException::withMessages(['version' => trim(($last ? "{$last['by']} changed this {$last['at']}." : 'This was changed meanwhile.').' Reload to see it, then make your change again.')]);
            }

            $before = collect($fields)->mapWithKeys(fn (string $field) => [$field => self::plain($record->getAttribute($field))]);
            $record->fill($values)->save();

            $changed = collect($record->getChanges())->except(['updated_at', 'updated_by_user_id'])->keys()
                ->mapWithKeys(fn (string $field) => [$field => in_array($field, $secret, true)
                    ? ['from' => '•••', 'to' => '•••']
                    : ['from' => $before[$field], 'to' => self::plain($record->getAttribute($field))]]);
            if ($changed->isNotEmpty()) {
                $this->recordAuditEvent->handle(AuditAction::Update, $record, ['settings' => $changed->all()]);
            }

            return $record;
        });
    }

    /** The version of a section as a page shows it: a hash of just these fields' values. */
    public static function version(Model $record, array $fields): string
    {
        return hash('sha256', json_encode(collect($fields)->sort()->mapWithKeys(fn (string $field) => [$field => self::plain($record->getAttribute($field))])->all()));
    }

    /**
     * The latest changes to these fields, newest first.
     *
     * @param  list<string>  $fields
     * @return Collection<int, array{field: string, from: mixed, to: mixed, by: string, at: string, at_iso: string}>
     */
    public static function history(Model $record, array $fields, int $limit = 20): Collection
    {
        return AuditLog::with('user')
            ->where('subject_type', $record->getMorphClass())
            ->where('subject_id', $record->getKey())
            ->where('action', AuditAction::Update)
            ->latest('occurred_at')
            ->limit(200)
            ->get()
            ->flatMap(fn (AuditLog $entry) => collect($entry->changes['settings'] ?? [])
                ->only($fields)
                ->map(fn (array $change, string $field) => [
                    'field' => $field,
                    'from' => $change['from'],
                    'to' => $change['to'],
                    'by' => $entry->user?->name ?? 'Vistora',
                    'at' => $entry->occurred_at->diffForHumans(),
                    'at_iso' => $entry->occurred_at->toIso8601String(),
                ])
                ->values())
            ->take($limit)
            ->values();
    }

    private static function plain(mixed $value): mixed
    {
        return $value instanceof BackedEnum ? $value->value : $value;
    }
}
