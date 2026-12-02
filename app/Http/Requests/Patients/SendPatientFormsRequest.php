<?php

namespace App\Http\Requests\Patients;

use App\Models\FormTemplate;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The forms to send a person from their chart: forms the clinic has in use, with something to ask. */
class SendPatientFormsRequest extends FormRequest
{
    /** Route middleware can:patients.edit. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'forms' => ['required', 'array', 'min:1', 'max:20'],
            'forms.*' => ['string', Rule::exists('form_templates', 'ulid')->where('organization_id', tenant_id())->where('is_active', true)],
        ];
    }

    public function messages(): array
    {
        return ['forms.required' => 'Pick the forms to send.'];
    }

    /** @return Collection<int, FormTemplate> */
    public function templates(): Collection
    {
        return FormTemplate::whereIn('ulid', $this->validated('forms'))->with('latestVersion')->orderBy('name')->get();
    }
}
