<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Settings\SaveSettings;
use BackedEnum;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A Settings page: its fields' values, the version it was opened with (SaveSettings) and its
 * history, loaded only when someone opens it.
 */
trait RendersSettingsPage
{
    /**
     * @param  list<string>  $fields
     * @param  array<string, string>  $labels  field => what the history calls it (in the clinic's words: :visits, :people…)
     * @param  array<string, mixed>  $props
     */
    protected function settingsPage(string $component, Model $record, array $fields, array $labels, array $props = []): Response
    {
        return Inertia::render($component, [
            ...$props,
            'values' => collect($fields)->mapWithKeys(fn (string $field) => [$field => match (true) {
                ($value = $record->getAttribute($field)) instanceof BackedEnum => $value->value,
                $value instanceof DateTimeInterface => $value->format('Y-m-d'),   // a date setting: the day, as the date picker takes it
                default => $value,
            }])->all(),
            'version' => SaveSettings::version($record, $fields),
            'history' => Inertia::optional(fn () => SaveSettings::history($record, $fields)->map(fn (array $change) => [...$change, 'label' => clinic_words($labels[$change['field']] ?? $change['field'])])),
        ]);
    }
}
