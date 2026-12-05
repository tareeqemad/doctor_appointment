<?php

namespace App\Actions\Forms;

use App\Enums\FormFieldType;
use App\Models\FormTemplate;
use App\Models\Measure;
use App\Models\MeasureItem;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;

/**
 * Gives a clinic a form for each standard questionnaire its specialties use (PHQ-9 and GAD-7 for
 * behavioral health), worded as published: the instructions to read, then each question with the
 * measure's answers. Safe to run again: a clinic's form for a measure is made once, and the clinic sends
 * it, never edits it (ScoreMeasure scores it when completed). Run with the default lists
 * (InstallDefaultConstants), so a new clinic and every clinic on a deploy get them.
 */
class InstallMeasureForms
{
    public function handle(Organization $organization): void
    {
        $measures = Measure::query()->where('is_active', true)
            ->whereIn('specialty_id', $organization->specialties()->pluck('specialties.id'))
            ->with('items.measure', 'choices')->get();

        DB::transaction(function () use ($organization, $measures) {
            foreach ($measures as $measure) {
                $form = FormTemplate::firstOrCreate(['organization_id' => $organization->id, 'measure_id' => $measure->id], ['name' => $measure->title()]);
                if ($form->versions()->doesntExist()) {
                    $form->versions()->create(['organization_id' => $organization->id, 'version' => 1, 'fields' => $this->fields($measure)]);
                }
            }
        });
    }

    /** @return list<array{key: string, type: string, label: string, help: null, required: bool, options: list<string>}> */
    private function fields(Measure $measure): array
    {
        $answers = $measure->choices->pluck('label')->all();

        return [
            ['key' => "{$measure->code}intro", 'type' => FormFieldType::Text->value, 'label' => $measure->instructions, 'help' => null, 'required' => false, 'options' => []],
            ...$measure->items->map(fn (MeasureItem $item) => [
                'key' => $item->fieldKey(), 'type' => FormFieldType::Choice->value, 'label' => $item->prompt, 'help' => null, 'required' => true, 'options' => $answers,
            ])->all(),
        ];
    }
}
