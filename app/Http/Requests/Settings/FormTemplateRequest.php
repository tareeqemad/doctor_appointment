<?php

namespace App\Http\Requests\Settings;

use App\Models\FormTemplate;
use App\Support\Forms\FormFields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Add or edit a form (form_templates and its latest version). */
class FormTemplateRequest extends FormRequest
{
    /** Clinic admins only (route middleware can:settings.manage). */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $template = $this->route('formTemplate');

        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('form_templates')->where('organization_id', tenant_id())->ignore($template instanceof FormTemplate ? $template->id : null)],
            'is_for_new_patients' => ['boolean'],
            'is_active' => ['boolean'],
            'needs_signature' => ['boolean'],
            ...FormFields::definitionRules(),
        ];
    }

    public function messages(): array
    {
        return [
            'name.unique' => 'Another form has this name.',
            'fields.required' => 'Add at least one question or text.',
            'fields.*.label.required' => 'Write the question (or the text to read).',
            'fields.*.options.*.required' => 'Fill in each choice, or remove it.',
        ];
    }

    /** @return array<int, callable(Validator): void> each choice question offers at least two choices */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty()) {
                foreach (FormFields::problems($this->fields()) as $field => $problem) {
                    $validator->errors()->add($field, $problem);
                }
            }
        }];
    }

    /** @return list<array<string, mixed>> */
    public function fields(): array
    {
        return FormFields::normalize($this->input('fields', []));
    }

    /** @return array{name: string, is_for_new_patients: bool, is_active: bool} */
    public function templateAttributes(): array
    {
        return ['name' => trim($this->input('name')), 'is_for_new_patients' => $this->boolean('is_for_new_patients'), 'is_active' => $this->boolean('is_active', true)];
    }
}
