<?php

namespace App\Support\Forms;

use App\Enums\FormFieldType;
use App\Models\PatientForm;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/**
 * A form's fields: how the clinic writes them (Settings → Forms), what an answer to each must be, how
 * answers read back, and the seal over a completed form. A field is
 * {key, type: FormFieldType, label, help, required, options}; text to read takes no answer.
 */
final class FormFields
{
    /** The most fields a form has, and the longest text to read (a consent can be long). */
    public const MOST_FIELDS = 100;

    public const LONGEST_TEXT = 20000;

    /** @return array<string, mixed> validation of a form's fields as the clinic writes them */
    public static function definitionRules(): array
    {
        return [
            'fields' => ['required', 'array', 'min:1', 'max:'.self::MOST_FIELDS],
            'fields.*.key' => ['required', 'string', 'regex:/^[a-z0-9]{6,26}$/', 'distinct'],
            'fields.*.type' => ['required', Rule::enum(FormFieldType::class)],
            'fields.*.label' => ['required', 'string', 'max:'.self::LONGEST_TEXT],
            'fields.*.help' => ['nullable', 'string', 'max:500'],
            'fields.*.required' => ['boolean'],
            'fields.*.options' => ['array', 'max:30'],
            'fields.*.options.*' => ['required', 'string', 'max:200'],
        ];
    }

    /**
     * Only what a field is made of: options only where it offers a choice (at least two), text to read is never required.
     *
     * @param  list<array<string, mixed>>  $fields
     * @return list<array{key: string, type: string, label: string, help: ?string, required: bool, options: list<string>}>
     */
    public static function normalize(array $fields): array
    {
        return array_values(array_map(function (array $field) {
            $type = FormFieldType::from($field['type']);

            return [
                'key' => $field['key'],
                'type' => $type->value,
                'label' => trim($field['label']),
                'help' => filled($field['help'] ?? null) ? trim($field['help']) : null,
                'required' => $type->isQuestion() && (bool) ($field['required'] ?? false),
                'options' => $type->hasOptions() ? array_values(array_unique(array_map('trim', $field['options'] ?? []))) : [],
            ];
        }, $fields));
    }

    /**
     * Whether each choice question has something to choose from (after normalize()).
     *
     * @param  list<array<string, mixed>>  $fields
     * @return array<string, string> field path → error
     */
    public static function problems(array $fields): array
    {
        return collect($fields)
            ->filter(fn (array $field) => FormFieldType::from($field['type'])->hasOptions() && count($field['options']) < 2)
            ->mapWithKeys(fn (array $field, int $i) => ["fields.{$i}.options" => 'Give at least two choices.'])
            ->all();
    }

    /**
     * What each answer must be. Saving on the way ($final false) checks only what was given; sending it,
     * every required question too.
     *
     * @param  list<array<string, mixed>>  $fields
     * @return array<string, mixed>
     */
    public static function answerRules(array $fields, bool $final): array
    {
        return collect($fields)
            ->filter(fn (array $field) => FormFieldType::from($field['type'])->isQuestion())
            ->flatMap(function (array $field) use ($final) {
                $presence = $final && $field['required'] ? 'required' : 'nullable';
                $key = "answers.{$field['key']}";

                return match (FormFieldType::from($field['type'])) {
                    FormFieldType::Short => [$key => [$presence, 'string', 'max:500']],
                    FormFieldType::Long => [$key => [$presence, 'string', 'max:10000']],
                    FormFieldType::Choice => [$key => [$presence, 'string', Rule::in($field['options'])]],
                    FormFieldType::Choices => [$key => [$presence, 'array', $final && $field['required'] ? 'min:1' : 'min:0'], "{$key}.*" => ['string', Rule::in($field['options'])]],
                    FormFieldType::YesNo => [$key => [$presence, Rule::in(['yes', 'no'])]],
                    FormFieldType::Date => [$key => [$presence, 'date_format:Y-m-d']],
                };
            })
            ->all();
    }

    /**
     * The answers to its own questions, nothing else (empty ones left out).
     *
     * @param  list<array<string, mixed>>  $fields
     * @param  array<string, mixed>  $answers
     * @return array<string, mixed>
     */
    public static function keep(array $fields, array $answers): array
    {
        $questions = collect($fields)->filter(fn (array $field) => FormFieldType::from($field['type'])->isQuestion())->pluck('key')->all();

        return array_filter(Arr::only($answers, $questions), fn ($answer) => filled($answer));
    }

    /**
     * The form as the clinic reads it: each field with its answer in words.
     *
     * @param  list<array<string, mixed>>  $fields
     * @param  array<string, mixed>  $answers
     * @return list<array{type: string, label: string, answer: ?string}>
     */
    public static function readable(array $fields, array $answers): array
    {
        return array_map(fn (array $field) => [
            'type' => $field['type'],
            'label' => $field['label'],
            'answer' => match (true) {
                ! FormFieldType::from($field['type'])->isQuestion() => null,
                ! filled($answers[$field['key']] ?? null) => null,
                is_array($answers[$field['key']]) => implode(', ', $answers[$field['key']]),
                $field['type'] === FormFieldType::YesNo->value => ucfirst($answers[$field['key']]),
                $field['type'] === FormFieldType::Date->value => date('m/d/Y', strtotime($answers[$field['key']])),
                default => (string) $answers[$field['key']],
            },
        ], $fields);
    }

    /** The seal of a completed form: what it asked (its version), what they answered and signed, who and when. */
    public static function seal(PatientForm $form): string
    {
        return hash('sha256', json_encode([
            'form' => $form->ulid,
            'patient' => $form->patient_id,
            'version' => $form->form_template_version_id,
            'fields' => $form->version->fields,
            'answers' => $form->answers,
            'signed_name' => $form->signed_name,
            'signature' => $form->signature,
            'completed_at' => $form->completed_at?->toIso8601String(),
            ...($form->signed_as ? ['signed_as' => $form->signed_as->value] : []),   // only where there is one: earlier forms stay sealed as they were
        ]));
    }
}
