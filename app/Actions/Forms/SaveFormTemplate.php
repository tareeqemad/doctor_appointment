<?php

namespace App\Actions\Forms;

use App\Models\FormTemplate;
use Illuminate\Support\Facades\DB;

/**
 * Saves a form (Settings → Forms). What it asks is versioned: a change to a version nobody was sent yet
 * edits it; a change to one already sent makes the next version, so every form sent before still reads
 * against the questions it answered.
 */
class SaveFormTemplate
{
    /**
     * @param  array{name: string, is_for_new_patients: bool, is_active: bool}  $attributes
     * @param  list<array<string, mixed>>  $fields  already normalized (FormFields::normalize)
     */
    public function handle(FormTemplate $template, array $attributes, array $fields, bool $needsSignature): FormTemplate
    {
        return DB::transaction(function () use ($template, $attributes, $fields, $needsSignature) {
            $template->fill($attributes)->save();
            $latest = $template->versions()->orderByDesc('version')->lockForUpdate()->first();
            $content = ['fields' => $fields, 'needs_signature' => $needsSignature];

            match (true) {
                $latest === null => $template->versions()->create(['version' => 1, ...$content]),
                $latest->fields === $fields && $latest->needs_signature === $needsSignature => null,   // nothing it asks changed
                $latest->forms()->exists() => $template->versions()->create(['version' => $latest->version + 1, ...$content]),
                default => $latest->update($content),
            };

            return $template;
        });
    }
}
