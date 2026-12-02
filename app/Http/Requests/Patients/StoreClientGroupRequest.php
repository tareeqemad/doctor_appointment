<?php

namespace App\Http\Requests\Patients;

use App\Enums\ClientGroupKind;
use App\Models\Patient;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/** A couple or family: who else is seen with this person (route middleware can:patients.edit). */
class StoreClientGroupRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(ClientGroupKind::class)],
            'people' => ['required', 'array', 'min:1', 'max:'.(ClientGroupKind::tryFrom((string) $this->input('kind')) ?? ClientGroupKind::Family)->mostOthers()],
            'people.*' => ['string', Rule::exists('patients', 'ulid')->where('organization_id', tenant_id())],
        ];
    }

    /** @return Collection<int, Patient> */
    public function others(): Collection
    {
        return Patient::whereIn('ulid', $this->validated('people'))->get();
    }

    public function messages(): array
    {
        return ['people.required' => clinic_words('Pick who else comes: the other :person.')];
    }
}
